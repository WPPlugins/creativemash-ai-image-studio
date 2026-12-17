<?php
/**
 * Bundled Google Gemini image model descriptors. Verified 2026-10-11 — see docs/provider-notes.md.
 *
 * @package AIImageStudio
 */

defined( 'ABSPATH' ) || exit;

// Wrapped in a function so these working variables stay local.
return ( static function (): array {
	$wide_ratios     = array( '1:1', '4:3', '3:4', '3:2', '2:3', '16:9', '9:16', '21:9', '4:5', '5:4', '4:1', '1:4', '8:1', '1:8' );
	$standard_ratios = array( '1:1', '4:3', '3:4', '3:2', '2:3', '16:9', '9:16', '21:9', '4:5', '5:4' );

	// Gemini token prices, USD per 1M tokens (paid tier, verified 2026-10-11 for Nano Banana 2.1).
	// Input is the same price for text and images; "thinking" is billed as text output.
	$pricing = array(
		'text_in'   => 1.5,
		'image_in'  => 1.5,
		'image_out' => 30,
		'text_out'  => 7.5,
	);

	$base = array(
		'text_to_image'             => true,
		'image_to_image'            => true,
		'multiple_reference_images' => true,
		'max_reference_images'      => 14,
		'arbitrary_dimensions'      => false,
		// Gemini has no quality or output-format parameter; those controls are hidden.
		'supported_qualities'       => array(),
		'supported_formats'         => array(),
		'conversational_editing'    => true,
		'max_prompt_chars'          => 30000,
	);

	return array(
		array(
			'id'           => 'gemini-nano-banana-2.1',
			'label'        => 'Nano Banana 2.1',
			'description'  => __( 'Latest high-efficiency model. Balanced quality and speed, 1K–4K.', 'creativemash-ai-image-studio' ),
			'status'       => 'stable',
			'badges'       => array( 'recommended', 'latest' ),
			'pricing'      => $pricing,
			'capabilities' => $base + array(
				'supported_aspect_ratios'    => $wide_ratios,
				'supported_resolutions'      => array( '1K', '2K', '4K' ),
				'max_style_reference_images' => 10,
			),
		),
		array(
			'id'           => 'gemini-3-pro-image',
			'label'        => 'Nano Banana Pro',
			'description'  => __( 'Highest quality and control.', 'creativemash-ai-image-studio' ),
			'status'       => 'stable',
			'badges'       => array( 'quality', 'premium' ),
			'capabilities' => $base + array(
				'supported_aspect_ratios'    => $standard_ratios,
				'supported_resolutions'      => array( '1K', '2K', '4K' ),
				'max_style_reference_images' => 6,
			),
		),
		array(
			'id'           => 'gemini-3.1-flash-lite-image',
			'label'        => 'Nano Banana 2 Lite',
			'description'  => __( 'Fastest and cheapest. 1K only.', 'creativemash-ai-image-studio' ),
			'status'       => 'stable',
			'badges'       => array( 'fast', 'cheap' ),
			'capabilities' => $base + array(
				'supported_aspect_ratios'    => $standard_ratios,
				'supported_resolutions'      => array( '1K' ),
				'max_style_reference_images' => 3,
			),
		),
		array(
			'id'           => 'gemini-3.1-flash-image',
			'label'        => 'Nano Banana 2',
			'description'  => __( 'Previous high-efficiency model.', 'creativemash-ai-image-studio' ),
			'status'       => 'stable',
			'badges'       => array(),
			'capabilities' => $base + array(
				'supported_aspect_ratios'    => $wide_ratios,
				'supported_resolutions'      => array( '1K', '2K', '4K' ),
				'max_style_reference_images' => 10,
			),
		),
		array(
			'id'            => 'gemini-2.5-flash-image',
			'label'         => 'Nano Banana (legacy)',
			'status'        => 'deprecated',
			'shutdown_date' => '2027-03-15',
			'capabilities'  => array_merge(
				$base,
				array(
					'supported_aspect_ratios' => $standard_ratios,
					'supported_resolutions'   => array( '1K' ),
					// Reference limit not documented; stay conservative.
					'max_reference_images'    => 3,
				)
			),
		),
	);
} )();
