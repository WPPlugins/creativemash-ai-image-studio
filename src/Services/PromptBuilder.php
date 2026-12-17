<?php
/**
 * Assembles the provider-neutral text prompt. The only place prompt text is composed.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Domain\Generation\OutputSettings;
use CreativeMash\AIImageStudio\Domain\Styles\StyleProfile;

defined( 'ABSPATH' ) || exit;

final class PromptBuilder {

	/** Starting points when a style is used with no text at all, so repeat runs differ. */
	public const FREE_IDEAS = array(
		'one large soft form low in the frame',
		'a single shape off-centre with plenty of empty space around it',
		'two forms meeting or overlapping',
		'horizontal bands stacked from top to bottom',
		'a stepped, block-like form rising from one edge',
		'a glow breaking in from one corner',
		'a few small forms scattered around a calm centre',
		'one tall vertical form',
		'a wide horizon with a bright point on it',
		'a form running off the edge of the frame',
	);

	/**
	 * Prompt for a new image.
	 *
	 * @param StyleProfile|null $style      Style, if any.
	 * @param array             $context    Cleaned post context, or empty when not used.
	 * @param string            $direction  Author direction, or '' when not used.
	 * @param OutputSettings    $output     Output settings.
	 * @param int               $ref_count  Number of reference images actually sent.
	 * @param string            $negative   Author's "things to avoid" (negative prompt) for this image.
	 * @param array             $subjects   Characters, logos and things to include ({ role, name }), sent after the style references.
	 */
	public function build( ?StyleProfile $style, array $context, string $direction, OutputSettings $output, int $ref_count, string $negative = '', array $subjects = array() ): string {
		$sections = array();
		$free     = $style && '' === implode( '', $context ) && '' === trim( $direction );

		if ( $free ) {
			$sections['TASK'] = 'No subject was given. Create an original abstract image in the style below, choosing your own shape, form and composition.';
		} else {
			$sections['TASK'] = '' !== implode( '', $context )
				? 'Create a new image for the supplied content.'
				: 'Create a new image based on the author art direction below.';
		}

		if ( $style && '' !== trim( $style->master_prompt ) ) {
			$sections['STYLE PROFILE'] = $this->colour_pair( trim( $style->master_prompt ), $direction, false );
		}

		if ( $ref_count > 0 && $subjects ) {
			$sections['REFERENCE GUIDANCE'] = sprintf(
				'The first %d supplied image%s style reference%s only: match palette, rendering style, line quality, lighting and composition approach. Create a new scene; do not copy %s. Do not reproduce logos or embedded text from %s unless explicitly requested.',
				$ref_count,
				1 === $ref_count ? ' is a' : 's are',
				1 === $ref_count ? '' : 's',
				1 === $ref_count ? 'it' : 'them',
				1 === $ref_count ? 'it' : 'them'
			);
		} elseif ( $ref_count > 0 ) {
			$sections['REFERENCE GUIDANCE'] = sprintf(
				'%d reference image%s supplied. Use %s as visual and style references only: match palette, rendering style, line quality, lighting and composition approach. Create a new scene; do not copy them. Do not reproduce logos or embedded text from them unless explicitly requested.',
				$ref_count,
				1 === $ref_count ? ' is' : 's are',
				1 === $ref_count ? 'it' : 'them'
			);
		}

		if ( $subjects ) {
			$sections['SUPPLIED SUBJECTS'] = $this->subjects( $subjects, $ref_count );
		}

		$brief = $this->visual_brief( $context, $direction, $style );
		if ( null !== $brief ) {
			$sections['VISUAL BRIEF'] = $brief;
		} else {
			$article = $this->article_block( $context );
			if ( '' !== $article ) {
				$sections['ARTICLE CONTEXT'] = $article;
			}
			if ( '' !== trim( $direction ) ) {
				$sections['AUTHOR ART DIRECTION'] = trim( $direction );
			}
			if ( $free ) {
				$sections['STARTING IDEA'] = sprintf( 'Start from %s. Treat it loosely, as a starting point, not a subject.', self::FREE_IDEAS[ random_int( 0, count( self::FREE_IDEAS ) - 1 ) ] );
			}
		}

		$sections['COMPOSITION / OUTPUT'] = $this->composition( $output, '' !== implode( '', $context ) );

		$avoid = $this->avoid( $style, $negative );
		if ( '' !== $avoid ) {
			$sections['AVOID'] = $avoid;
		}

		$sections['FINAL INSTRUCTIONS'] = 'Produce one finished image. Translate the ideas into a clear visual concept or metaphor rather than a literal stock-photo scene. Avoid generated typography, captions, watermarks and logos unless the style profile or author explicitly requests text.';

		return $this->render( $sections, 'generate' );
	}

	/**
	 * Prompt for refining an existing candidate. The candidate is the first input image.
	 */
	public function build_refinement( ?StyleProfile $style, string $change, array $context, string $direction, OutputSettings $output, int $ref_count, string $negative = '', array $subjects = array() ): string {
		$sections = array();

		$sections['TASK'] = 'Edit the first supplied image. Keep its overall concept, composition, palette and style, and change only what the change request asks for.';

		$sections['CHANGE REQUEST'] = trim( $change );

		if ( $style && '' !== trim( $style->master_prompt ) ) {
			$sections['STYLE PROFILE'] = $this->colour_pair( trim( $style->master_prompt ), $change, true );
		}

		if ( $ref_count > 0 && $subjects ) {
			$sections['REFERENCE GUIDANCE'] = sprintf( 'Images 2 to %d are style references only. Keep the edited image consistent with them. Do not reproduce logos or embedded text from them.', 1 + $ref_count );
		} elseif ( $ref_count > 0 ) {
			$sections['REFERENCE GUIDANCE'] = 'Images after the first are style references only. Keep the edited image consistent with them. Do not reproduce logos or embedded text from them.';
		}
		if ( $subjects ) {
			$sections['SUPPLIED SUBJECTS'] = $this->subjects( $subjects, 1 + $ref_count );
		}

		$original = array();
		if ( '' !== ( $context['title'] ?? '' ) ) {
			$original[] = 'Article title: ' . $context['title'];
		}
		if ( '' !== trim( $direction ) ) {
			$original[] = 'Original art direction: ' . trim( $direction );
		}
		if ( $original ) {
			$sections['ORIGINAL CONTEXT'] = implode( "\n", $original );
		}

		$sections['COMPOSITION / OUTPUT'] = $this->composition( $output, false );

		$avoid = $this->avoid( $style, $negative );
		if ( '' !== $avoid ) {
			$sections['AVOID'] = $avoid;
		}

		$sections['FINAL INSTRUCTIONS'] = 'Return one finished image. Avoid generated typography unless the change request explicitly asks for text.';

		return $this->render( $sections, 'refine' );
	}

	/**
	 * A style can list colour pairs under a "Colour pairs:" line, one per line as
	 * "- Name: #RRGGBB #RRGGBB". The list is swapped for a single pair, so the model never sees
	 * the others: the one the author names, otherwise a random one. When refining, the image keeps
	 * its colours unless the change request names a pair.
	 *
	 * @param string $prompt  Style master prompt.
	 * @param string $request Author direction, or the change request when refining.
	 * @param bool   $refine  Refining an existing image.
	 */
	private function colour_pair( string $prompt, string $request, bool $refine ): string {
		$pattern = '/^[ \t]*colou?r pairs:[ \t]*\R((?:[ \t]*[-*][ \t]*[^\r\n:]+:[ \t]*#[0-9a-f]{6}[ \t,\/]+#[0-9a-f]{6}[ \t]*(?:\R|$))+)/im';
		if ( ! preg_match( $pattern, $prompt, $m ) ) {
			return $prompt;
		}
		preg_match_all( '/^[ \t]*[-*][ \t]*([^\r\n:]+):[ \t]*(#[0-9a-f]{6})[ \t,\/]+(#[0-9a-f]{6})/im', $m[1], $rows, PREG_SET_ORDER );

		$pick = null;
		foreach ( $rows as $row ) {
			if ( '' !== $request && false !== stripos( $request, trim( $row[1] ) ) ) {
				$pick = $row;
				break;
			}
		}
		if ( ! $pick && $refine ) {
			$line = 'Colours: keep the two colours already used in the first image.';
		} else {
			$pick = $pick ?? $rows[ wp_rand( 0, count( $rows ) - 1 ) ];
			$line = sprintf( 'Colours for this image: %s, %s and %s. Use only these two.', trim( $pick[1] ), strtoupper( $pick[2] ), strtoupper( $pick[3] ) );
		}
		return rtrim( str_replace( $m[0], $line . "\n", $prompt ) );
	}

	/**
	 * Style guides, characters, logos and things to include, one line each, numbered after the images sent
	 * before them. Names let the author point at an image with @Name in their direction.
	 *
	 * @param array $subjects Each { role, name }.
	 * @param int   $before   Images sent before these (style references, plus the candidate when refining).
	 */
	private function subjects( array $subjects, int $before ): string {
		$lines = array();
		foreach ( array_values( $subjects ) as $i => $subject ) {
			$n     = $before + $i + 1;
			$name  = trim( (string) ( $subject['name'] ?? '' ) );
			$quote = '' !== $name ? sprintf( ' "%s"', str_replace( '"', "'", $name ) ) : '';
			switch ( $subject['role'] ?? 'include' ) {
				case 'style_guide':
					$lines[] = sprintf( 'Image %d is a style guide%s: a reference sheet of the rules for this style, such as colours, characters, shapes and how things are drawn. Follow its rules closely, but do not copy the sheet itself, its layout, labels or text.', $n, $quote );
					break;
				case 'character':
					$lines[] = sprintf( 'Image %d is a character%s. Keep this person recognisably the same: face, hair, skin tone, build and the way they dress. Pose and expression may change to suit the scene.', $n, '' !== $name ? ' called' . $quote : '' );
					break;
				case 'logo':
					$lines[] = sprintf( 'Image %d is a logo%s. Reproduce it faithfully: exact shapes, proportions, colours and lettering, with nothing added or changed. Put it where the art direction says, or where it sits naturally; keep it small unless asked otherwise.', $n, '' !== $name ? $quote : '' );
					break;
				default:
					$lines[] = sprintf( 'Image %d shows%s, a product, place or object the author wants in the picture. Include it recognisably, keeping its key shapes, colours and details.', $n, '' !== $name ? $quote : ' something' );
			}
		}
		$lines[] = 'Where the art direction says @Name, it means the image of that name. Characters and objects are drawn in the same style as the rest of the image, as part of a new scene rather than pasted in; logos are kept as they are. If the art direction says how to use any of these images, follow it, even where that departs from the style.';
		return implode( "\n", $lines );
	}

	/**
	 * Style "avoid" rules plus the author's negative prompt. Neither provider has a separate
	 * negative-prompt parameter, so both go into the prompt text.
	 */
	private function avoid( ?StyleProfile $style, string $negative ): string {
		$parts = array();
		if ( $style && '' !== trim( $style->avoid_prompt ) ) {
			$parts[] = trim( $style->avoid_prompt );
		}
		if ( '' !== trim( $negative ) ) {
			$parts[] = 'Also avoid, for this image: ' . trim( $negative );
		}
		return implode( "\n", $parts );
	}

	private function article_block( array $context ): string {
		$lines = array();
		if ( '' !== ( $context['title'] ?? '' ) ) {
			$lines[] = 'Title: ' . $context['title'];
		}
		if ( '' !== ( $context['excerpt'] ?? '' ) ) {
			$lines[] = 'Summary: ' . $context['excerpt'];
		}
		if ( '' !== ( $context['body'] ?? '' ) ) {
			$lines[] = "Article text:\n" . $context['body'];
		}
		return implode( "\n", $lines );
	}

	private function composition( OutputSettings $output, bool $is_featured ): string {
		$lines   = array();
		$lines[] = sprintf( 'Aspect ratio %s (%s).', $output->aspect_ratio, $output->orientation() );
		if ( $output->has_exact_size() ) {
			$lines[] = sprintf( 'The image will be centre-cropped to %dx%d, so keep important content away from the edges.', $output->width, $output->height );
		}
		if ( $is_featured ) {
			$lines[] = 'This is a featured image for an article: keep the focal subject clear and away from the edges so it survives cropping in thumbnails and social previews, with comfortable negative space.';
		}
		return implode( ' ', $lines );
	}

	private function visual_brief( array $context, string $direction, ?StyleProfile $style ): ?string {
		/**
		 * Optional Visual Director stage. Return a VisualDirectorInterface to enable it.
		 *
		 * @param VisualDirectorInterface|null $director Default none.
		 */
		$director = apply_filters( 'cmais_visual_director', null );
		if ( ! $director instanceof VisualDirectorInterface ) {
			return null;
		}
		$brief = $director->brief( $context, $direction, $style );
		return ( null !== $brief && '' !== trim( $brief ) ) ? trim( $brief ) : null;
	}

	private function render( array $sections, string $operation ): string {
		$out = array();
		foreach ( $sections as $title => $body ) {
			$out[] = '[' . $title . "]\n" . $body;
		}
		$prompt = implode( "\n\n", $out );

		/**
		 * Filter the final assembled prompt.
		 *
		 * @param string $prompt    Prompt text.
		 * @param array  $sections  Sections keyed by heading.
		 * @param string $operation generate|refine.
		 */
		return (string) apply_filters( 'cmais_final_prompt', $prompt, $sections, $operation );
	}
}
