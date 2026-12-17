<?php
/**
 * The generation domain: create, regenerate, refine, accept and discard candidates.
 *
 * Not coupled to REST: controllers pass plain arrays in and get plain arrays back, so a queue
 * or hosted backend can drive the same service later.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Backends\BackendRouter;
use CreativeMash\AIImageStudio\Domain\Generation\GenerationRecord;
use CreativeMash\AIImageStudio\Domain\Generation\GenerationRequest;
use CreativeMash\AIImageStudio\Domain\Generation\GenerationResult;
use CreativeMash\AIImageStudio\Domain\Generation\ImageEditRequest;
use CreativeMash\AIImageStudio\Domain\Generation\PreparedImage;
use CreativeMash\AIImageStudio\Infrastructure\Database\GenerationRepository;
use CreativeMash\AIImageStudio\Providers\ProviderManager;
use CreativeMash\AIImageStudio\Providers\WordPress\WordPressAiProvider;
use CreativeMash\AIImageStudio\Services\Generation\ModelResolver;
use CreativeMash\AIImageStudio\Services\Generation\ProgressStore;
use CreativeMash\AIImageStudio\Services\Generation\RequestInput;
use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\Capabilities;
use CreativeMash\AIImageStudio\Support\ErrorCodes;
use CreativeMash\AIImageStudio\Support\Logger;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown: REST returns them as JSON (rendered as
// text by the editor) and admin screens pass them through esc_html().
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

final class GenerationService {

	/** Max simultaneous generations per user. */
	public const MAX_CONCURRENT = 2;

	/** Rows stuck in processing longer than this are treated as dead. */
	public const STUCK_AFTER = 15 * MINUTE_IN_SECONDS;

	private GenerationRepository $repo;
	private StyleService $styles;
	private SettingsService $settings;
	private ProviderManager $providers;
	private ModelCatalogService $catalog;
	private PostContextService $context;
	private PromptBuilder $prompts;
	private ReferenceImageService $references;
	private TempAssetStore $temp;
	private MediaService $media;
	private ImageFinisher $finisher;
	private ?LogThumbStore $thumbs;
	private ?PricingService $pricing;
	private ?VisionService $vision;
	private BackendRouter $backends;
	private ModelResolver $resolver;
	private ProgressStore $progress;

	public function __construct(
		GenerationRepository $repo,
		StyleService $styles,
		SettingsService $settings,
		ProviderManager $providers,
		ModelCatalogService $catalog,
		PostContextService $context,
		PromptBuilder $prompts,
		ReferenceImageService $references,
		TempAssetStore $temp,
		MediaService $media,
		BackendRouter $backends,
		ImageFinisher $finisher,
		?LogThumbStore $thumbs = null,
		?PricingService $pricing = null,
		?VisionService $vision = null
	) {
		$this->repo       = $repo;
		$this->styles     = $styles;
		$this->settings   = $settings;
		$this->providers  = $providers;
		$this->catalog    = $catalog;
		$this->context    = $context;
		$this->prompts    = $prompts;
		$this->references = $references;
		$this->temp       = $temp;
		$this->media      = $media;
		$this->backends   = $backends;
		$this->finisher   = $finisher;
		$this->thumbs     = $thumbs;
		$this->pricing    = $pricing;
		$this->vision     = $vision;
		$this->resolver   = new ModelResolver( $providers, $catalog, $settings );
		$this->progress   = new ProgressStore( $temp );
	}

	/* ------------------------------------------------------------------
	 * Public operations
	 * ------------------------------------------------------------------ */

	/** Assemble the prompt without calling a provider (Advanced preview). */
	public function preview( array $raw_input, int $user_id ): array {
		$input = RequestInput::normalize( $raw_input );
		$this->authorize_source( $input );
		$plan = $this->plan( $input, false );

		return array(
			'prompt'     => $plan['prompt'],
			'provider'   => $plan['provider'],
			'model'      => $plan['model']->id,
			'model_label' => $plan['model']->label,
			'references' => count( $plan['reference_ids'] ) + count( $plan['subjects'] ),
			'warnings'   => $plan['warnings'],
		);
	}

	public function create( array $raw_input, int $user_id ): array {
		$input = RequestInput::normalize( $raw_input );
		$this->authorize_source( $input );

		// Idempotency: the same client request returns the same result rather than generating twice.
		if ( '' !== $input['client_request_id'] ) {
			$existing = $this->repo->find_by_client_request( $user_id, $input['client_request_id'] );
			if ( $existing ) {
				if ( in_array( $existing->status, array( GenerationRecord::STATUS_CANDIDATE, GenerationRecord::STATUS_ACCEPTED ), true ) ) {
					return $this->present( $existing );
				}
				if ( in_array( $existing->status, array( GenerationRecord::STATUS_PENDING, GenerationRecord::STATUS_PROCESSING ), true ) ) {
					throw new AisException( ErrorCodes::BUSY );
				}
			}
		}

		$this->remember_choice( $user_id, $input );

		return $this->run( $input, $user_id, GenerationRecord::OP_GENERATE, null );
	}

	public const CHOICE_META = 'cmais_ai_choice';

	/**
	 * Each person's last AI choice becomes their default. Choosing the recommended one
	 * (no provider or model) clears it.
	 */
	private function remember_choice( int $user_id, array $input ): void {
		if ( '' === $input['provider'] && '' === $input['model'] ) {
			delete_user_meta( $user_id, self::CHOICE_META );
			return;
		}
		update_user_meta(
			$user_id,
			self::CHOICE_META,
			array(
				'provider' => $input['provider'],
				'model'    => $input['model'],
			)
		);
	}

	public function regenerate( string $uuid, array $raw_input, int $user_id ): array {
		$previous = $this->load_owned( $uuid, $user_id );
		$input    = $this->stored_input( $previous, $raw_input );
		$this->authorize_source( $input );
		$input['client_request_id'] = RequestInput::normalize( $raw_input )['client_request_id'];

		return $this->run( $input, $user_id, GenerationRecord::OP_REGENERATE, $previous );
	}

	public function refine( string $uuid, array $raw_input, int $user_id ): array {
		$previous = $this->load_owned( $uuid, $user_id );
		if ( ! $previous->is_candidate() ) {
			throw new AisException( GenerationRecord::STATUS_ACCEPTED === $previous->status ? ErrorCodes::INVALID_REQUEST : ErrorCodes::CANDIDATE_EXPIRED );
		}
		$source_path = $this->temp->path_for( (string) $previous->temp_token, (string) $previous->mime_type );
		if ( null === $source_path ) {
			throw new AisException( ErrorCodes::CANDIDATE_EXPIRED );
		}

		$change = trim( sanitize_textarea_field( (string) ( $raw_input['instruction'] ?? '' ) ) );
		if ( '' === $change ) {
			throw new AisException( ErrorCodes::INVALID_REQUEST, __( 'What should change?', 'creativemash-ai-image-studio' ) );
		}

		$input                      = $this->stored_input( $previous, $raw_input );
		$input['provider']          = $previous->provider;
		$input['model']             = $previous->model;
		$input['client_request_id'] = RequestInput::normalize( $raw_input )['client_request_id'];
		$this->authorize_source( $input );

		$source = new PreparedImage( $source_path, (string) $previous->mime_type, 'candidate.' . TempAssetStore::ALLOWED_MIMES[ $previous->mime_type ] );

		return $this->run( $input, $user_id, GenerationRecord::OP_REFINE, $previous, $source, mb_substr( $change, 0, 2000 ) );
	}

	/** Automatic alt text for a preview (Settings > Features). Its cost is added to the image. */
	public function alt_text( string $uuid, int $user_id ): array {
		if ( ! $this->vision || ! $this->settings->feature_on( 'alt_text' ) ) {
			throw new AisException( ErrorCodes::INVALID_REQUEST, __( 'Automatic alt text is turned off in Settings.', 'creativemash-ai-image-studio' ) );
		}
		$record = $this->load_owned( $uuid, $user_id );
		if ( ! $record->is_candidate() ) {
			throw new AisException( ErrorCodes::CANDIDATE_EXPIRED );
		}
		// Written once per preview: a reload asks again, but gets the saved text without a new AI call.
		if ( '' !== (string) ( $record->usage['alt_text'] ?? '' ) ) {
			return array( 'alt' => (string) $record->usage['alt_text'] );
		}
		$result                     = $this->vision->alt_text( $record );
		$record->usage['alt_text'] = (string) $result['alt'];
		if ( null !== $result['cost'] ) {
			$record->usage['alt_cost'] = round( (float) ( $record->usage['alt_cost'] ?? 0 ) + $result['cost'], 6 );
		}
		$this->repo->update( $record );
		do_action( 'cmais_log_event', 'alt_text_written', array( 'object_type' => 'generation', 'generation_uuid' => $record->uuid, 'provider' => $record->provider ) );
		return array( 'alt' => $result['alt'] );
	}

	public function get( string $uuid, int $user_id ): array {
		return $this->present( $this->load_owned( $uuid, $user_id ) );
	}

	/**
	 * Accept a candidate into the Media Library. Idempotent: accepting twice returns the same attachment.
	 *
	 * @param array $options { set_featured?:bool, alt?:string, title?:string }
	 */
	public function accept( string $uuid, array $options, int $user_id ): array {
		$record       = $this->load_owned( $uuid, $user_id );
		$set_featured = ! empty( $options['set_featured'] );

		if ( ! current_user_can( 'upload_files' ) ) {
			throw new AisException( ErrorCodes::FORBIDDEN, __( "You don't have permission to add images to the Media Library.", 'creativemash-ai-image-studio' ) );
		}
		$post_id      = (int) $record->source_post_id;

		if ( $set_featured ) {
			if ( $post_id <= 0 ) {
				throw new AisException( ErrorCodes::INVALID_REQUEST, __( "This image wasn't made for a post, so it can't be a featured image.", 'creativemash-ai-image-studio' ) );
			}
			$this->assert_can_edit_post( $post_id );
			if ( ! post_type_supports( (string) get_post_type( $post_id ), 'thumbnail' ) ) {
				throw new AisException( ErrorCodes::INVALID_REQUEST, __( "This post type doesn't support featured images.", 'creativemash-ai-image-studio' ) );
			}
		}

		// Already accepted (double click, retry after a network blip): reuse the attachment.
		if ( GenerationRecord::STATUS_ACCEPTED === $record->status && $record->attachment_id && get_post( $record->attachment_id ) ) {
			if ( $set_featured ) {
				set_post_thumbnail( $post_id, $record->attachment_id );
			}
			return $this->present( $record, array(), $set_featured );
		}

		if ( ! $record->is_candidate() ) {
			throw new AisException( ErrorCodes::CANDIDATE_EXPIRED );
		}

		// Claim the record so a concurrent accept cannot create a second attachment.
		if ( ! $this->repo->transition( (int) $record->id, GenerationRecord::STATUS_CANDIDATE, GenerationRecord::STATUS_PROCESSING ) ) {
			$fresh = $this->repo->find( (int) $record->id );
			if ( $fresh && GenerationRecord::STATUS_ACCEPTED === $fresh->status && $fresh->attachment_id ) {
				return $this->present( $fresh, array(), $set_featured );
			}
			throw new AisException( ErrorCodes::BUSY );
		}

		$path = $this->temp->path_for( (string) $record->temp_token, (string) $record->mime_type );
		if ( null === $path ) {
			$record->status = GenerationRecord::STATUS_EXPIRED;
			$this->repo->update( $record );
			throw new AisException( ErrorCodes::CANDIDATE_EXPIRED );
		}

		$title = trim( sanitize_text_field( (string) ( $options['title'] ?? '' ) ) );
		if ( '' === $title ) {
			$title = $post_id ? (string) get_the_title( $post_id ) : '';
		}

		try {
			$attachment_id = $this->media->commit(
				$record,
				$path,
				array(
					'title'     => $title,
					'alt'       => (string) ( $options['alt'] ?? '' ),
					'attach_to' => $set_featured ? $post_id : 0,
				)
			);
		} catch ( AisException $e ) {
			$this->repo->transition( (int) $record->id, GenerationRecord::STATUS_PROCESSING, GenerationRecord::STATUS_CANDIDATE );
			throw $e;
		}

		if ( $set_featured ) {
			set_post_thumbnail( $post_id, $attachment_id );
		}

		$record->status        = GenerationRecord::STATUS_ACCEPTED;
		$record->attachment_id = $attachment_id;
		$record->expires_at    = null;
		$this->repo->update( $record );

		$this->temp->delete( (string) $record->temp_token );
		delete_transient( $this->request_transient( $record->uuid ) );

		/**
		 * Fires after a candidate is committed to the Media Library.
		 *
		 * @param int              $attachment_id Attachment ID.
		 * @param GenerationRecord $record        Generation record.
		 * @param bool             $set_featured  Whether it was set as the featured image.
		 */
		do_action( 'cmais_generation_accepted', $attachment_id, $record, $set_featured );

		return $this->present( $record, array(), $set_featured );
	}

	/**
	 * Throw a preview away.
	 *
	 * @param string $uuid    Generation.
	 * @param int    $user_id Owner.
	 * @param bool   $stopped It arrived after the person pressed Stop.
	 */
	public function discard( string $uuid, int $user_id, bool $stopped = false ): array {
		$record = $this->load_owned( $uuid, $user_id );
		$status = $stopped ? GenerationRecord::STATUS_STOPPED : GenerationRecord::STATUS_DISCARDED;

		if ( $record->is_candidate() && $this->repo->transition( (int) $record->id, GenerationRecord::STATUS_CANDIDATE, $status ) ) {
			$this->temp->delete( (string) $record->temp_token );
			delete_transient( $this->request_transient( $record->uuid ) );
			$record->status = $status;

			/**
			 * Fires after a candidate is discarded.
			 *
			 * @param GenerationRecord $record Generation record.
			 */
			do_action( 'cmais_generation_discarded', $record );
		}
		// Accepted images are never deleted here; discarding only clears the preview.
		return array(
			'id'     => $record->uuid,
			'status' => $record->status,
		);
	}

	/**
	 * Delete images from the Images page: their picture and history copies go, and they leave
	 * the list. Reports keep their cost and count. Saved images stay in the Media Library; a
	 * live preview is discarded first.
	 *
	 * @param string[] $uuids   Images to remove.
	 * @param int      $user_id Who is asking: their own images, or anyone's with "See everyone's reports".
	 * @return int How many were removed.
	 */
	public function remove_from_history( array $uuids, int $user_id ): int {
		$all     = user_can( $user_id, Capabilities::MANAGE_ALL_GENERATIONS );
		$removed = 0;
		foreach ( array_slice( array_unique( $uuids ), 0, 200 ) as $uuid ) {
			$record = wp_is_uuid( (string) $uuid ) ? $this->repo->find_by_uuid( (string) $uuid ) : null;
			if ( ! $record || ( $record->user_id !== $user_id && ! $all ) ) {
				continue;
			}
			if ( $record->is_candidate() && $this->repo->transition( (int) $record->id, GenerationRecord::STATUS_CANDIDATE, GenerationRecord::STATUS_DISCARDED ) ) {
				$this->temp->delete( (string) $record->temp_token );
				delete_transient( $this->request_transient( $record->uuid ) );
			}
			$this->thumbs->delete( (string) ( $record->usage['thumb'] ?? '' ) );
			$this->repo->hide( (int) $record->id );
			++$removed;
		}
		if ( $removed ) {
			do_action(
				'cmais_log_event',
				'images_removed',
				array(
					'object_type' => 'images',
					/* translators: %d: number of images */
					'detail'      => sprintf( _n( '%d image', '%d images', $removed, 'creativemash-ai-image-studio' ), $removed ),
				)
			);
		}
		return $removed;
	}

	/**
	 * A saved image was deleted from the Media Library: record it, so Reports and the
	 * activity log stay accurate. Runs on the core `delete_attachment` action.
	 */
	public function on_attachment_deleted( int $attachment_id ): void {
		$record = $this->repo->find_by_attachment( $attachment_id );
		if ( ! $record || ! $this->repo->transition( (int) $record->id, GenerationRecord::STATUS_ACCEPTED, GenerationRecord::STATUS_DELETED ) ) {
			return;
		}
		$record->status = GenerationRecord::STATUS_DELETED;

		/**
		 * Fires after an image saved from AI Image Studio is deleted from the Media Library.
		 *
		 * @param GenerationRecord $record        Generation record.
		 * @param int              $attachment_id The deleted attachment.
		 */
		do_action( 'cmais_generation_deleted', $record, $attachment_id );
	}

	/* ------------------------------------------------------------------
	 * Core pipeline
	 * ------------------------------------------------------------------ */

	private function run( array $input, int $user_id, string $operation, ?GenerationRecord $parent, ?PreparedImage $edit_source = null, string $change = '' ): array {
		if ( $this->repo->count_processing_for_user( $user_id, self::STUCK_AFTER ) >= self::MAX_CONCURRENT ) {
			throw new AisException( ErrorCodes::BUSY );
		}

		$plan = $this->plan( $input, null !== $edit_source, $change );
		$this->check_limits( $user_id, (int) $plan['count'] );

		$record                       = new GenerationRecord();
		$record->client_request_id    = '' !== $input['client_request_id'] ? $input['client_request_id'] : null;
		$record->user_id              = $user_id;
		$record->source_post_id       = $input['source']['post_id'] ?: null;
		$record->style_id             = $plan['style'] ? $plan['style']->id : null;
		$record->backend              = $this->backends->active()->get_id();
		$record->provider             = $plan['provider'];
		$record->model                = $plan['model']->id;
		$record->operation            = $operation;
		$record->parent_generation_id = $parent ? $parent->id : null;
		$record->status               = GenerationRecord::STATUS_PROCESSING;
		$record->prompt_hash          = hash( 'sha256', $plan['prompt'] );
		$record->request              = $this->loggable_input( $input, $plan );
		if ( '' !== $change ) {
			// The editor's short change request (not article text), shown in the activity log.
			$record->request['change'] = $change;
		}
		$record                       = $this->repo->insert( $record );

		$prepared = array();
		$started  = microtime( true );

		try {
			if ( function_exists( 'set_time_limit' ) ) {
				// Image generation can take up to three minutes; some hosts count that wait against the limit.
				@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
			}

			// Style references first, then characters, logos and other subjects; the prompt numbers them in this order.
			$refs     = $this->references->prepare( array_merge( $plan['reference_ids'], array_column( $plan['subjects'], 'id' ) ) );
			$prepared = $refs['images'];
			$plan['warnings'] = array_merge( $plan['warnings'], $refs['warnings'] );

			$request = null !== $edit_source ? new ImageEditRequest( $edit_source ) : new GenerationRequest();
			$request->provider        = $plan['provider'];
			$request->model           = $plan['model']->id;
			$request->prompt          = $plan['prompt'];
			$request->references      = $prepared;
			$request->output          = $plan['output'];
			$request->idempotency_key = $record->uuid;
			$request->user_id         = $user_id;
			$request->count           = $plan['count'];
			$request->partial_images  = $plan['partial_images'];
			if ( $request->partial_images > 0 && '' !== $input['client_request_id'] ) {
				$client_id           = $input['client_request_id'];
				$total               = $request->partial_images;
				$request->on_partial = function ( string $bytes, int $index ) use ( $client_id, $user_id, $total ) {
					$this->progress->save_progress( $client_id, $user_id, $bytes, $index, $total );
				};
			}

			/**
			 * Filter the provider-neutral request just before it is sent.
			 *
			 * @param GenerationRequest $request Request.
			 * @param GenerationRecord  $record  Log record.
			 */
			$request = apply_filters( 'cmais_generation_request', $request, $record );

			$backend = $this->backends->active();
			$result  = $request instanceof ImageEditRequest ? $backend->edit( $request ) : $backend->generate( $request );

			// Exact size, format and JPEG quality are applied here so every provider behaves the same.
			// Several options can come back from one request; each becomes its own candidate.
			$stored = array();
			foreach ( $result->all_images() as $i => $image ) {
				try {
					$finished         = $this->finisher->finish( $image['bytes'], $plan['output'] );
					$plan['warnings'] = array_merge( $plan['warnings'], $finished['warnings'] );
					$stored[]         = $this->temp->store( $finished['bytes'] ) + array( 'text' => (string) $image['text'] );
				} catch ( AisException $e ) {
					if ( 0 === $i ) {
						throw $e;
					}
					$plan['warnings'][] = __( "One option couldn't be used and was left out.", 'creativemash-ai-image-studio' );
				}
			}
		} catch ( AisException $e ) {
			$this->record_failure( $record, $e->get_error_code(), $e->getMessage() );
			throw $e;
		} catch ( \Throwable $e ) {
			Logger::debug( 'Unexpected generation failure', array( 'error' => $e->getMessage() ) );
			$this->record_failure( $record, ErrorCodes::UNKNOWN, ErrorCodes::message( ErrorCodes::UNKNOWN ) );
			throw new AisException( ErrorCodes::UNKNOWN );
		} finally {
			$this->references->cleanup( $prepared );
			$this->progress->clear_progress( $input['client_request_id'], $user_id );
		}

		$duration = (int) round( ( microtime( true ) - $started ) * 1000 );
		$count    = count( $stored );
		// Usage is reported for the whole request; share it between the options.
		$share = array();
		foreach ( $result->usage as $key => $value ) {
			$share[ $key ] = is_numeric( $value ) ? $value / $count : $value;
		}
		// WordPress AI: price the model WordPress actually used, at its provider's published prices.
		list( $price_provider, $price_model ) = WordPressAiProvider::ID === $record->provider
			? array( $record->model, (string) ( $share['wp_model'] ?? '' ) )
			: array( $record->provider, $record->model );
		$cost = $this->pricing ? $this->pricing->cost_for( $price_provider, $price_model, $share ) : array(
			'cost'   => null,
			'source' => '',
		);

		$records = array();
		foreach ( $stored as $i => $file ) {
			if ( $i > 0 ) {
				$sibling                    = clone $record;
				$sibling->id                = null;
				$sibling->uuid              = '';
				$sibling->client_request_id = null;
				$record_i                   = $this->repo->insert( $sibling );
			} else {
				$record_i = $record;
			}
			$record_i->batch_uuid          = $count > 1 ? $record->uuid : null;
			$record_i->status              = GenerationRecord::STATUS_CANDIDATE;
			$record_i->temp_token          = $file['token'];
			$record_i->temp_path           = $file['path'];
			$record_i->mime_type           = $file['mime'];
			$record_i->width               = $file['width'];
			$record_i->height              = $file['height'];
			$record_i->provider_request_id = $result->provider_request_id;
			$record_i->usage               = $share + array(
				'duration_ms' => $duration,
				'options'     => $count,
			);
			// Estimated cost at the time of generation (from reported usage, else the admin's price per image).
			if ( null !== $cost['cost'] ) {
				$record_i->usage['cost']        = round( $cost['cost'], 6 );
				$record_i->usage['cost_source'] = $cost['source'];
			}
			$record_i->expires_at = gmdate( 'Y-m-d H:i:s', time() + $this->settings->temp_ttl() );
			// A small copy for the history and activity log, kept even if the preview is discarded.
			if ( $this->thumbs ) {
				$thumb = $this->thumbs->create( $file['path'] );
				if ( '' !== $thumb ) {
					$record_i->usage['thumb'] = $thumb;
				}
			}
			$this->repo->update( $record_i );

			// Keep the request only as long as the candidate lives, with just the shortened post
			// text that was sent to the AI rather than the whole article.
			$kept                      = $input;
			$kept['source']['content'] = $this->context->clean_body( (string) ( $input['source']['content'] ?? '' ) );
			set_transient( $this->request_transient( $record_i->uuid ), $kept, $this->settings->temp_ttl() );
			$records[] = $record_i;
		}

		// The new candidates replace the one they came from (and, for regenerate, its sibling options).
		if ( $parent ) {
			$replaced = ( $parent->batch_uuid && GenerationRecord::OP_REFINE !== $operation ) ? $this->repo->candidates_in_batch( $parent->batch_uuid ) : array( $parent );
			foreach ( $replaced as $old ) {
				if ( $old->is_candidate() && $this->repo->transition( (int) $old->id, GenerationRecord::STATUS_CANDIDATE, GenerationRecord::STATUS_SUPERSEDED ) ) {
					$this->temp->delete( (string) $old->temp_token );
					delete_transient( $this->request_transient( $old->uuid ) );
				}
			}
		}

		$options = array();
		foreach ( $records as $i => $record_i ) {
			/**
			 * Fires when a candidate has been generated.
			 *
			 * @param GenerationRecord $record Record.
			 * @param GenerationResult $result Provider-neutral result.
			 */
			do_action( 'cmais_generation_completed', $record_i, $result );
			$options[] = $this->present( $record_i, $plan['warnings'], false );
		}

		$response            = $options[0];
		$response['options'] = $count > 1 ? $options : array();
		return $response;
	}

	/**
	 * Resolve style, provider, model, output settings, references and prompt.
	 */
	private function plan( array $input, bool $is_edit, string $change = '' ): array {
		$warnings = array();

		$style = null;
		if ( $input['style_id'] > 0 ) {
			$style = $this->styles->get( $input['style_id'] );
			if ( ! $style || ! $style->is_usable() ) {
				throw new AisException( ErrorCodes::INVALID_REQUEST, __( "That style isn't available.", 'creativemash-ai-image-studio' ) );
			}
		}

		// Sources.
		$context = array();
		if ( $input['use_post_content'] ) {
			$context = $this->context->build( $input['source'] );
			if ( $this->context->is_empty( $context ) ) {
				$context = array();
			}
		}
		$direction = $input['use_direction'] ? $input['direction'] : '';

		// With a style and no text, the style makes a free abstract image (see PromptBuilder).
		if ( ! $is_edit && ! $style && array() === $context && '' === $direction && '' === $input['prompt_override'] ) {
			throw new AisException( ErrorCodes::NO_DIRECTION );
		}

		list( $provider_id, $model, $model_warnings ) = $this->resolver->resolve_model( $input, $style );
		$warnings = array_merge( $warnings, $model_warnings );
		$caps     = $model->capabilities;

		if ( $is_edit && ! $this->providers->get( $provider_id )->supports_editing( $model->id ) ) {
			throw new AisException( ErrorCodes::UNSUPPORTED_SETTING, __( "This model can't refine images.", 'creativemash-ai-image-studio' ) );
		}

		$output = $this->resolver->resolve_output( $input, $style, $caps );

		// References: the style's images, optionally narrowed by the user to a subset (in style order).
		// Locked (Settings > Features, or the style itself): all of the style's images are used.
		$selected   = $style ? $style->reference_ids : array();
		$can_choose = $this->settings->feature_on( 'choose_refs' ) && ! ( $style && $style->lock_refs );
		if ( $can_choose && is_array( $input['reference_ids'] ) ) {
			$chosen   = array_flip( $input['reference_ids'] );
			$selected = array_values( array_filter( $selected, static fn( $id ) => isset( $chosen[ $id ] ) ) );
		}
		// Style images set the look and go first. Characters, logos and things to include
		// ("subjects") follow, each with a role and name the prompt can refer to.
		$reference_ids = array();
		$subjects      = array();
		foreach ( $selected as $id ) {
			$role = $style ? $style->reference_role( $id ) : 'style';
			if ( 'style' === $role ) {
				$reference_ids[] = $id;
			} else {
				$subjects[] = array(
					'id'   => $id,
					'role' => $role,
					'name' => $style->reference_name( $id ),
				);
			}
		}
		// The person's own images (Settings > Features).
		if ( $this->settings->feature_on( 'own_images' ) && ! ( $style && $style->lock_own ) && current_user_can( 'upload_files' ) ) {
			foreach ( (array) ( $input['own_images'] ?? array() ) as $img ) {
				if ( ! wp_attachment_is_image( $img['id'] ) || ! current_user_can( 'read_post', $img['id'] ) ) {
					/* translators: %d: attachment ID */
					$warnings[] = sprintf( __( "Image #%d isn't available and wasn't sent.", 'creativemash-ai-image-studio' ), $img['id'] );
				} elseif ( 'style' === $img['role'] ) {
					$reference_ids[] = (int) $img['id'];
				} else {
					$subjects[] = $img;
				}
			}
		}
		// Style guides lead the supplied images, so their rules are read first.
		usort( $subjects, static fn( $a, $b ) => (int) ( 'style_guide' !== $a['role'] ) <=> (int) ( 'style_guide' !== $b['role'] ) );
		$total = count( $reference_ids ) + count( $subjects );

		$slots = $caps->max_reference_images - ( $is_edit ? 1 : 0 );
		// Connections that take fewer images (WordPress AI): send the first ones and say so.
		if ( $caps->trim_references && $total > max( 0, $slots ) ) {
			$keep          = max( 0, $slots );
			$reference_ids = array_slice( $reference_ids, 0, $keep );
			$subjects      = array_slice( $subjects, 0, max( 0, $keep - count( $reference_ids ) ) );
			$warnings[]    = 0 === $keep
				? __( "This connection can't take reference images here, so none were sent.", 'creativemash-ai-image-studio' )
				/* translators: %d: number of images */
				: sprintf( _n( 'This connection takes %d reference image, so only the first was sent.', 'This connection takes %d reference images, so only the first ones were sent.', $keep, 'creativemash-ai-image-studio' ), $keep );
			$total         = count( $reference_ids ) + count( $subjects );
		}
		if ( $total > max( 0, $slots ) ) {
			throw new AisException(
				ErrorCodes::TOO_MANY_REFERENCES,
				0 >= $slots
					? __( "This model can't use reference images.", 'creativemash-ai-image-studio' )
					/* translators: 1: max images, 2: count */
					: sprintf( __( 'This model accepts up to %1$d reference images; %2$d are selected.', 'creativemash-ai-image-studio' ), $slots, $total ),
				array(
					'max'   => max( 0, $slots ),
					'count' => $total,
				)
			);
		}
		if ( null !== $caps->max_style_reference_images && count( $reference_ids ) > $caps->max_style_reference_images ) {
			/* translators: %d: number of images */
			$warnings[] = sprintf( __( 'This model works best with up to %d reference images.', 'creativemash-ai-image-studio' ), $caps->max_style_reference_images );
		}

		// Prompt.
		if ( '' !== $input['prompt_override'] ) {
			$prompt = $input['prompt_override'];
		} elseif ( $is_edit ) {
			$prompt = $this->prompts->build_refinement( $style, $change, $context, $direction, $output, count( $reference_ids ), $input['negative'], $subjects );
		} else {
			$prompt = $this->prompts->build( $style, $context, $direction, $output, count( $reference_ids ), $input['negative'], $subjects );
		}

		// Several options per request (Settings > Features), within what the model allows.
		$count = 1;
		if ( ! $is_edit && $this->settings->feature_on( 'options' ) ) {
			$count = max( 1, min( (int) $input['count'], (int) $this->settings->feature( 'options' )['max'], max( 1, $caps->max_images_per_request ) ) );
		}
		// Live previews while generating, when the model can stream them.
		$partials = 0;
		// Previews from the provider don't say which option they belong to, so only for one image.
		if ( 1 === $count && $this->settings->feature_on( 'live_preview' ) && $caps->max_partial_images > 0 ) {
			$partials = max( 0, min( (int) $this->settings->feature( 'live_preview' )['steps'], $caps->max_partial_images ) );
		}

		return array(
			'count'          => $count,
			'partial_images' => $partials,
			'style'         => $style,
			'provider'      => $provider_id,
			'model'         => $model,
			'output'        => $output,
			'reference_ids' => $reference_ids,
			'subjects'      => $subjects,
			'prompt'        => $prompt,
			'warnings'      => $warnings,
		);
	}

	/* ------------------------------------------------------------------
	 * Input handling
	 * ------------------------------------------------------------------ */

	/** The request behind an existing record: the live transient, else the log copy plus fresh source text. */
	private function stored_input( GenerationRecord $record, array $raw_input ): array {
		$input = get_transient( $this->request_transient( $record->uuid ) );
		if ( is_array( $input ) ) {
			return $input;
		}
		$logged = $record->request['input'] ?? null;
		if ( ! is_array( $logged ) ) {
			throw new AisException( ErrorCodes::CANDIDATE_EXPIRED );
		}
		// The log never holds article text; take it from the editor again if sent.
		$fresh            = RequestInput::normalize( $raw_input );
		$logged['source'] = array_merge( $fresh['source'], array( 'post_id' => (int) $record->source_post_id ) );
		return RequestInput::normalize( $logged );
	}

	/** What goes into the permanent log: no article body or excerpt; what was typed unless turned off; the full prompt only when debugging. */
	private function loggable_input( array $input, array $plan ): array {
		$logged                      = $input;
		$logged['source']['content'] = '';
		$logged['source']['excerpt'] = '';
		$logged['prompt_override']   = '' !== $input['prompt_override'] ? '[override]' : '';
		if ( ! $this->settings->get( 'keep_prompts', true ) ) {
			$logged['direction'] = '';
			$logged['negative']  = '';
		}

		$data = array(
			'input'         => $logged,
			'reference_ids' => $plan['reference_ids'],
			'subjects'      => $plan['subjects'],
			'output'        => $plan['output']->to_array(),
		);
		if ( $this->settings->get( 'debug_prompt_logging' ) ) {
			$data['prompt'] = $plan['prompt'];
		}
		return $data;
	}

	/**
	 * Spending limits (Settings > AI connections): images per person per day, and a monthly
	 * budget for the whole site. Administrators aren't held to the daily limit; the budget
	 * applies to everyone.
	 */
	private function check_limits( int $user_id, int $count ): void {
		$tz    = wp_timezone();
		$utc   = new \DateTimeZone( 'UTC' );
		$daily = (int) $this->settings->get( 'daily_limit', 0 );
		if ( $daily > 0 && ! user_can( $user_id, 'manage_options' ) ) {
			$today = ( new \DateTimeImmutable( 'today', $tz ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			if ( $this->repo->count_made_since( $user_id, $today ) + $count > $daily ) {
				throw new AisException(
					ErrorCodes::LIMIT_REACHED,
					/* translators: %d: images per day */
					sprintf( _n( "You've reached today's limit of %d image. It resets at midnight.", "You've reached today's limit of %d images. It resets at midnight.", $daily, 'creativemash-ai-image-studio' ), $daily )
				);
			}
		}
		// The budget uses the estimated costs, so it only applies while they're shown.
		$budget = $this->settings->shows_costs() ? (float) $this->settings->get( 'monthly_budget', 0 ) : 0.0;
		if ( $budget > 0 ) {
			$month = ( new \DateTimeImmutable( 'first day of this month midnight', $tz ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			if ( $this->repo->spend_since( $month ) >= $budget ) {
				throw new AisException( ErrorCodes::LIMIT_REACHED, __( "This month's budget has been reached. An administrator can change it in Settings.", 'creativemash-ai-image-studio' ) );
			}
		}
	}

	private function request_transient( string $uuid ): string {
		return 'cmais_req_' . md5( $uuid );
	}

	/* ------------------------------------------------------------------
	 * Permissions
	 * ------------------------------------------------------------------ */

	private function authorize_source( array $input ): void {
		$post_id = $input['source']['post_id'];
		if ( $post_id <= 0 ) {
			return;
		}
		$this->assert_can_edit_post( $post_id );
		$type = (string) get_post_type( $post_id );
		if ( ! $this->settings->is_supported_post_type( $type ) ) {
			throw new AisException( ErrorCodes::INVALID_REQUEST, __( "AI images aren't enabled for this post type.", 'creativemash-ai-image-studio' ) );
		}
	}

	private function assert_can_edit_post( int $post_id ): void {
		if ( ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			throw new AisException( ErrorCodes::FORBIDDEN );
		}
	}

	private function load_owned( string $uuid, int $user_id ): GenerationRecord {
		if ( ! wp_is_uuid( $uuid ) ) {
			throw new AisException( ErrorCodes::NOT_FOUND );
		}
		$record = $this->repo->find_by_uuid( $uuid );
		if ( ! $record ) {
			throw new AisException( ErrorCodes::NOT_FOUND );
		}
		if ( $record->user_id !== $user_id && ! user_can( $user_id, Capabilities::MANAGE_ALL_GENERATIONS ) ) {
			// Same response as "not found" so IDs cannot be probed.
			throw new AisException( ErrorCodes::NOT_FOUND );
		}
		if ( $record->source_post_id && ! current_user_can( 'edit_post', (int) $record->source_post_id ) ) {
			throw new AisException( ErrorCodes::FORBIDDEN );
		}
		return $record;
	}

	private function record_failure( GenerationRecord $record, string $code, string $message ): void {
		$record->status        = GenerationRecord::STATUS_FAILED;
		$record->error_code    = $code;
		$record->error_message = mb_substr( Logger::scrub_string( $message ), 0, 500 );
		$this->repo->update( $record );

		/**
		 * Fires when a generation fails.
		 *
		 * @param GenerationRecord $record Record (status failed, with error_code).
		 */
		do_action( 'cmais_generation_failed', $record );
	}

	/* ------------------------------------------------------------------
	 * Output
	 * ------------------------------------------------------------------ */

	/**
	 * The person's unsaved previews, so they come back after the page reloads.
	 *
	 * @param int $user_id User.
	 * @param int $post_id The post being edited, or 0 for the Studio.
	 */
	public function open_previews( int $user_id, int $post_id ): array {
		$out = array();
		foreach ( $this->repo->open_candidates( $user_id, $post_id ) as $record ) {
			$item = $this->present( $record );
			// Skip any whose temporary file has already gone.
			if ( ! empty( $item['image_url'] ) ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	public function present( GenerationRecord $record, array $warnings = array(), bool $featured_set = false, array $extra = array() ): array {
		$image_url = null;
		if ( $record->is_candidate() && $record->temp_token && $record->mime_type && $this->temp->path_for( $record->temp_token, $record->mime_type ) ) {
			$image_url = $this->temp->url_for( $record->temp_token, $record->mime_type );
		}

		$model_label = $record->model;
		$can_refine  = false;
		if ( $this->providers->has( $record->provider ) ) {
			try {
				$descriptor  = $this->catalog->find( $record->provider, $record->model );
				$model_label = $descriptor ? $descriptor->label : $record->model;
				$can_refine  = $this->providers->get( $record->provider )->supports_editing( $record->model );
			} catch ( AisException $e ) {
				$model_label = $record->model;
			}
		}

		$attachment = null;
		if ( $record->attachment_id && get_post( $record->attachment_id ) ) {
			$attachment = array(
				'id'        => $record->attachment_id,
				'url'       => wp_get_attachment_url( $record->attachment_id ),
				'thumbnail' => wp_get_attachment_image_url( $record->attachment_id, 'medium' ),
				'edit_url'  => get_edit_post_link( $record->attachment_id, 'raw' ),
			);
		}

		return array(
			'id'             => $record->uuid,
			'status'         => $record->status,
			'operation'      => $record->operation,
			'image_url'      => $image_url,
			'width'          => $record->width,
			'height'         => $record->height,
			'mime_type'      => $record->mime_type,
			'provider'       => $record->provider,
			'provider_label' => $this->providers->has( $record->provider ) ? $this->providers->get( $record->provider )->get_label() : $record->provider,
			'model'          => $record->model,
			'model_label'    => $model_label,
			'style_id'       => $record->style_id,
			'source_post_id' => $record->source_post_id,
			'can_refine'     => $can_refine,
			'attachment'     => $attachment,
			'featured_set'   => $featured_set,
			'expires_at'     => $record->expires_at ? mysql_to_rfc3339( $record->expires_at ) : null,
			'warnings'       => array_values( array_unique( $warnings ) ),
			'batch'          => $record->batch_uuid,
			// Estimated cost, only while estimates are shown (Settings › AI connections › Costs).
			'cost'           => $this->settings->shows_costs() && isset( $record->usage['cost'] ) ? (float) $record->usage['cost'] : null,
		) + $extra;
	}

	/** The latest in-progress preview for a request this user is waiting on. */
	public function progress( string $client_id, int $user_id ): array {
		return $this->progress->latest( $client_id, $user_id );
	}
}
