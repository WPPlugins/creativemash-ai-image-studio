<?php
/**
 * Bundled OpenAI image model descriptors. Verified 2026-10-11 — see docs/provider-notes.md.
 *
 * @package AIImageStudio
 */

defined( 'ABSPATH' ) || exit;

// Wrapped in a function so these working variables stay local.
return ( static function (): array {
	$flexible_ratios = array( '1:1', '4:3', '3:4', '3:2', '2:3', '16:9', '9:16', '21:9', '4:5', '5:4' );
	$fixed_ratios    = array( '1:1', '3:2', '2:3' );
	$formats         = array( 'png', 'jpeg', 'webp' );

	// OpenAI token prices, USD per 1M tokens (standard tier, verified 2026-10-11). Text output isn't billed.
	$pricing = array(
		'text_in'   => 5,
		'image_in'  => 8,
		'image_out' => 30,
	);

	$current = array(
		'max_images_per_request'    => 10,
		'text_to_image'             => true,
		'image_to_image'            => true,
		'multiple_reference_images' => true,
		'max_reference_images'      => 16,
		'arbitrary_dimensions'      => true,
		'supported_aspect_ratios'   => $flexible_ratios,
		'supported_resolutions'     => array( '1K', '2K', '4K' ),
		'supported_formats'         => $formats,
		'conversational_editing'    => false,
		'max_prompt_chars'          => 32000,
	);

	$legacy = array(
		'text_to_image'             => true,
		'image_to_image'            => true,
		'multiple_reference_images' => true,
		'max_reference_images'      => 16,
		'arbitrary_dimensions'      => false,
		'supported_aspect_ratios'   => $fixed_ratios,
		'supported_resolutions'     => array( '1K' ),
		'supported_qualities'       => array( 'auto', 'low', 'medium', 'high' ),
		'supported_formats'         => $formats,
		'max_prompt_chars'          => 32000,
	);

	return array(
		array(
			'id'           => 'gpt-image-2.5-sunburst',
			'label'        => 'GPT-Image-2.5 Sunburst',
			'description'  => __( 'Best quality. Generation and editing with up to 16 input images.', 'creativemash-ai-image-studio' ),
			'status'       => 'stable',
			'badges'       => array( 'recommended', 'quality', 'latest' ),
			'pricing'      => $pricing,
			'capabilities' => $current + array(
				'max_partial_images'     => 3,
				'supported_qualities'    => array( 'auto', 'low', 'medium', 'high', 'xhigh', 'max' ),
			),
		),
		array(
			'id'           => 'gpt-image-2.5-flare',
			'label'        => 'GPT-Image-2.5 Flare',
			'description'  => __( 'Fast, high-quality everyday generation.', 'creativemash-ai-image-studio' ),
			'status'       => 'stable',
			'badges'       => array( 'fast', 'latest' ),
			'pricing'      => $pricing,
			'capabilities' => $current + array(
				'max_partial_images'     => 3,
				'supported_qualities'    => array( 'auto', 'low', 'medium', 'high', 'xhigh', 'max' ),
			),
		),
		array(
			'id'           => 'gpt-image-2',
			'label'        => 'GPT-Image-2',
			'description'  => __( 'Previous generation.', 'creativemash-ai-image-studio' ),
			'status'       => 'stable',
			'badges'       => array(),
			'pricing'      => $pricing,
			// Streaming previews aren't confirmed for gpt-image-2, so they stay off for it.
			'capabilities' => $current + array(
				'supported_qualities'    => array( 'auto', 'low', 'medium', 'high' ),
			),
		),
		array(
			'id'            => 'gpt-image-1.5',
			'label'         => 'GPT-Image-1.5',
			'status'        => 'deprecated',
			'shutdown_date' => '2026-12-01',
			'capabilities'  => $legacy,
		),
		array(
			'id'            => 'gpt-image-1-mini',
			'label'         => 'GPT-Image-1 Mini',
			'status'        => 'deprecated',
			'shutdown_date' => '2026-12-01',
			'capabilities'  => $legacy,
		),
		array(
			'id'            => 'chatgpt-image-latest',
			'label'         => 'ChatGPT Image (latest)',
			'status'        => 'deprecated',
			'shutdown_date' => '2026-12-01',
			'capabilities'  => $legacy,
		),
		array(
			'id'            => 'gpt-image-1',
			'label'         => 'GPT-Image-1',
			'status'        => 'deprecated',
			'shutdown_date' => '2026-10-23',
			'capabilities'  => $legacy,
		),
	);
} )();
