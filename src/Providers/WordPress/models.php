<?php
/**
 * The image routes WordPress's own AI connection (Settings > Connectors) offers, one per
 * provider plugin. Capabilities are what those provider plugins pass on, checked against
 * their code (ai-provider-for-google 1.x, ai-provider-for-openai 1.2) on 2026-10-17.
 *
 * @package AIImageStudio
 */

defined( 'ABSPATH' ) || exit;

return array(
	array(
		'id'           => 'google',
		'label'        => __( 'Google Gemini (via WordPress)', 'creativemash-ai-image-studio' ),
		'description'  => __( 'Up to 6 reference images, 10 shapes. Sizes up to about 1K; exact cost not reported.', 'creativemash-ai-image-studio' ),
		'status'       => 'stable',
		'badges'       => array( 'recommended' ),
		'capabilities' => array(
			'text_to_image'             => true,
			'image_to_image'            => true,
			'multiple_reference_images' => true,
			'max_reference_images'      => 6,
			'trim_references'           => true,
			'supported_aspect_ratios'   => array( '1:1', '16:9', '4:3', '3:2', '5:4', '9:16', '3:4', '2:3', '4:5', '21:9' ),
			'supported_resolutions'     => array( '1K' ),
			'supported_qualities'       => array(),
			'supported_formats'         => array(),
			'max_prompt_chars'          => 30000,
			'max_images_per_request'    => 1,
		),
	),
	array(
		'id'           => 'openai',
		'label'        => __( 'OpenAI (via WordPress)', 'creativemash-ai-image-studio' ),
		'description'  => __( 'Only 1 reference image, square or 3:2 shapes, sizes up to about 1.5K; exact cost not reported.', 'creativemash-ai-image-studio' ),
		'status'       => 'stable',
		'badges'       => array(),
		'capabilities' => array(
			'text_to_image'             => true,
			'image_to_image'            => true,
			'multiple_reference_images' => false,
			'max_reference_images'      => 1,
			'trim_references'           => true,
			'supported_aspect_ratios'   => array( '1:1', '3:2', '2:3' ),
			'supported_resolutions'     => array( '1K' ),
			'supported_qualities'       => array(),
			'supported_formats'         => array( 'png', 'jpeg', 'webp' ),
			'max_prompt_chars'          => 30000,
			'max_images_per_request'    => 4,
		),
	),
);
