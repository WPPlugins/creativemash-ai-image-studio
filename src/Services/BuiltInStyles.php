<?php
/**
 * Style Profiles that ship with the plugin. Each is added once per site; after that it
 * belongs to the site, so edits stick and a deleted one stays deleted.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Admin\StylePostType;
use CreativeMash\AIImageStudio\Domain\Styles\StyleProfile;

defined( 'ABSPATH' ) || exit;

final class BuiltInStyles {

	/** Keys of the built-in styles already added to this site. */
	public const OPTION = 'cmais_builtin_styles';

	/** Marks a Media Library image copied from resources/, so it is only added once. */
	private const FILE_META = '_cmais_builtin_file';

	/** Adds any built-in style this site hasn't had yet. Cheap when there is nothing to do. */
	public static function maybe_seed(): void {
		$done = (array) get_option( self::OPTION, array() );
		$todo = array_diff_key( self::all(), array_flip( $done ) );
		if ( ! $todo ) {
			return;
		}
		foreach ( $todo as $key => $style ) {
			$id = wp_insert_post(
				array(
					'post_type'   => StylePostType::POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => $style['name'],
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				continue;
			}
			$meta                  = array_merge( StyleProfile::FIELDS, $style['meta'] );
			$meta['reference_ids'] = self::import_references( $style['references'] ?? array() );
			// Bundled example sheets are style guides: rules to follow, not images to copy.
			foreach ( array_values( $style['references'] ?? array() ) as $i => $file ) {
				if ( 'style_guide' === ( $style['roles'][ $file ] ?? '' ) && isset( $meta['reference_ids'][ $i ] ) ) {
					$meta['reference_meta'][ $meta['reference_ids'][ $i ] ] = array(
						'role' => 'style_guide',
						'name' => $style['name'] . ' guide',
					);
				}
			}
			foreach ( $meta as $field => $value ) {
				update_post_meta( $id, StyleProfile::META_PREFIX . $field, $value );
			}
			$done[] = $key;
		}
		update_option( self::OPTION, array_values( $done ), false );
	}

	/**
	 * Copies the style's bundled reference images into the Media Library, once each.
	 *
	 * @param string[] $files Paths under resources/.
	 * @return int[] Attachment IDs.
	 */
	public static function import_references( array $files ): array {
		$ids = array();
		foreach ( $files as $file ) {
			$found = get_posts(
				array(
					'post_type'   => 'attachment',
					'post_status' => 'inherit',
					'meta_key'    => self::FILE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'  => $file, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'fields'      => 'ids',
					'numberposts' => 1,
				)
			);
			if ( $found ) {
				$ids[] = (int) $found[0];
				continue;
			}
			$source = CMAIS_DIR . 'resources/' . $file;
			if ( ! is_readable( $source ) ) {
				continue;
			}
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$tmp = wp_tempnam( wp_basename( $file ) );
			if ( ! $tmp || ! copy( $source, $tmp ) ) {
				continue;
			}
			$id = media_handle_sideload(
				array(
					'name'     => wp_basename( $file ),
					'tmp_name' => $tmp,
				),
				0
			);
			if ( is_wp_error( $id ) ) {
				wp_delete_file( $tmp );
				continue;
			}
			update_post_meta( $id, self::FILE_META, $file );
			$ids[] = (int) $id;
		}
		return $ids;
	}

	/** @return array<string, array{name:string, meta:array, references?:string[], roles?:array<string,string>}> */
	public static function all(): array {
		return array(
			'vertical-lines' => array(
				'name'       => 'Vertical Line Duotone',
				'meta'       => array(
					'description'   => 'Two-colour images built only from evenly spaced vertical bars, like a photo rebuilt from barcode lines. A random colour pair each time.',
					'master_prompt' => self::vertical_lines_prompt(),
					'avoid_prompt'  => 'Icons, symbols, outlines, diagrams, charts, user-interface elements, text, logos or watermarks; dashed or broken bars; bent, wavy or tilted bars; uneven spacing; hairline bars; blur, smudges, halos, grain, noise or moiré; extra colours, gradients or shadows; solid silhouettes; panels, borders or duplicated scenes; frayed or splintered bar edges; specks or fragments between bars; detail drawn between or across the bars.',
					'aspect_ratio'  => '16:9',
					// Fine straight bars come out soft at lower quality.
					'quality'       => 'high',
				),
				// Examples first (the first one is the style's preview), then the style guide.
				'references' => array(
					'styles/vertical-lines/portrait.webp',
					'styles/vertical-lines/sunset.webp',
					'styles/vertical-lines/lighthouse.webp',
					'styles/vertical-lines/style-guide.webp',
				),
				'roles'      => array( 'styles/vertical-lines/style-guide.webp' => 'style_guide' ),
			),
			'blue-isometric-editorial' => array(
				'name'       => 'Blue Isometric Editorial',
				'meta'       => array(
					'description'   => 'Flat blue editorial illustrations: isometric shapes, small figures, soft grain.',
					'master_prompt' => self::blue_isometric_prompt(),
					'avoid_prompt'  => 'Photorealism; stock photography styling; glossy CGI; clay renders; cartoon styling; plastic materials; hyper-detailed faces; dramatic lens effects; neon colours; orange, red, yellow or green accents; other illustration styles; text; labels; logos.',
					'aspect_ratio'  => '16:9',
				),
				'references' => array(
					'styles/blue-isometric/example-1.webp',
					'styles/blue-isometric/example-2.webp',
					'styles/blue-isometric/example-3.webp',
					'styles/blue-isometric/example-4.webp',
					'styles/blue-isometric/example-5.webp',
					'styles/blue-isometric/style-guide.webp',
				),
				'roles'      => array( 'styles/blue-isometric/style-guide.webp' => 'style_guide' ),
			),
			'modular-scanline-grid' => array(
				'name' => 'Modular Scanline Grid',
				'meta' => array(
					'description'   => 'Abstract geometric artwork built from vertical scanlines, modular blocks and moiré patterns.',
					'master_prompt' => self::modular_scanline_prompt(),
					'avoid_prompt'  => 'Ordinary coloured rectangles with stripes placed over them; flat solid colour fills; smooth digital gradients; glossy effects; photorealism; painterly textures; rounded shapes; conventional illustration; people, objects or icons; 3D rendering; text; logos; frames or decorative borders; random glitch effects not tied to the grid.',
					'aspect_ratio'  => '16:9',
				),
				'references' => array(
					'styles/modular-scanline/city.webp',
					'styles/modular-scanline/momentum.webp',
					'styles/modular-scanline/connection.webp',
				),
			),
		);
	}

	private static function blue_isometric_prompt(): string {
		return <<<'PROMPT'
Use the supplied reference artwork and style guide as the strict visual reference. The new image must look as though it belongs to exactly the same illustration series.

STYLE
A sophisticated editorial conceptual illustration with:
- simplified isometric / elevated three-quarter perspective
- large abstract architectural or geometric forms
- small, stylised human figures
- strong use of negative space
- subtle printed-paper grain across the entire image
- clean geometry with slightly softened edges
- restrained dimensional shading
- long, soft directional shadows
- an intelligent, conceptual business metaphor rather than a literal corporate stock image

COLOUR PALETTE
Use only this palette:
- Dark navy: #1A438B
- Primary blue: #3170E8
- Light blue: #619AEE
- Off-white: #FAF9F8
- Light grey: #E0E0DC
- Dark grey: #868780
Blues dominate: dark navy for background, depth and voids; light blue for large surfaces, platforms and structures; primary blue for focal objects, movement and emphasis; off-white and grey only as supporting colours. No orange, red, yellow, green, neon or unrelated accent colours.

CHARACTERS
- Small relative to the environment, with simplified, elegant proportions and minimal facial detail.
- Editorial and illustrative rather than stock characters.
- Understated business clothing in blue, navy, white and neutral grey.
- Natural poses: walking, leaning, pushing, observing, collaborating, pointing or carrying objects.
- No cartoon characters, exaggerated expressions or photorealistic people.

OBJECTS AND METAPHORS
Reduce business ideas to simple forms: cubes, spheres, cylinders, walls, pits, platforms, paths, bridges, openings, blocks, documents and geometric structures. One strong visual metaphor per illustration.

COMPOSITION
Simple and graphic, never overcrowded, with generous negative space around the main concept. Where it suits, leave clean dark areas where copy could sit later. The illustration contains no text, logos or lettering.

LIGHTING
Soft, directional light with strong but elegant contrast between light and shadow. Slightly dramatic is fine, but it should feel like an editorial illustration, not cinematic CGI.

TEXTURE
The same subtle tactile grain and printed-paper texture on backgrounds, architecture, objects, clothing and shadows: visible but refined.

MOST IMPORTANT RULE
The subject, composition and metaphor can change completely from image to image. The palette, character treatment, perspective, grain, lighting, geometry, shading and overall visual language stay consistent with this illustration system.
PROMPT;
	}

	private static function modular_scanline_prompt(): string {
		return <<<'PROMPT'
An abstract modernist graphic built on a strict modular grid: computational, graphic and structured rather than illustrative.

CONSTRUCTION
- Build the whole composition from rectangular and square blocks aligned to an underlying geometric grid.
- Every shape is made of closely spaced vertical lines. No flat solid colour fills. Colour, depth and form come from changes in line density, thickness, spacing, brightness and overlapping line patterns.
- Treat the vertical lines like pixels or ASCII characters: large rectangles emerge from hundreds of parallel strokes, never drawn as ordinary filled rectangles.
- Imagine a low-resolution drawing system whose only tool is a vertical line: the entire image is thousands of those lines grouped into rectangular regions on a modular grid. Every visible coloured area keeps the vertical line structure; almost no flat colour.

COMPOSITION
- A clear modular grid, with most edges aligned to it. Mostly rectangles, squares and vertical columns; keep the geometry simple.
- Mix large architectural blocks with smaller square modules. Blocks may overlap, intersect and step into one another while staying on the grid.
- Some areas use very fine, tightly packed lines; others wider or heavier lines, with occasional abrupt shifts in width or spacing. Line density creates light and dark.
- Where blocks overlap, create moiré, optical interference, darker bands and subtle colour mixing.
- Strong asymmetry, large areas of negative space and dense areas of line geometry; enough negative space that the image never becomes noisy.
- Influences: early computer graphics, CRT scanlines, plotter graphics, woven digital patterns and experimental modernist poster design.

SUBJECT
- Represent the topic abstractly through the grid, never literally: suggest it with scale, placement, density, rhythm and colour.
- No people, objects, icons or literal illustrations unless the author asks for them.
- The subject shapes the composition without breaking the scanline system.

COLOUR
- A limited palette of four to eight colours chosen to suit the subject, from deep burgundy, dark purple, black, cream, pale yellow, muted cyan, red, orange and occasional bright magenta.
- Dark areas may dominate; cream or pale tones give contrast; bright colours are controlled accents, not the whole image.
- Colour changes happen within the rectangular grid structure.
- Colours feel slightly imperfect and analogue rather than digitally pristine.

TEXTURE
Restrained analogue print imperfections: faint grain, minor registration shifts, moiré where line fields overlap. Keep the grid and line structure clear; the image still looks deliberately designed.

OUTPUT
Keep important detail away from the outer edges, as themes may crop the image, and keep the central idea readable at thumbnail size.
PROMPT;
	}

	private static function vertical_lines_prompt(): string {
		return <<<'PROMPT'
A two-colour vertical line halftone. The whole image is made of evenly spaced, perfectly straight vertical bars running the full height of the canvas, about 40 bars across the width, like the style guide.

Every mark in the image is part of a vertical bar. There are no filled shapes, no outlines and no areas of any third colour: light areas are simply the background colour showing between thin bars.

Colour pairs:
- Signal Red: #FFEB00 #F03419
- Electric Blue: #18CE0B #1012CC
- Digital Magenta: #00E5F0 #EF00E8
- Ultraviolet: #FF00D4 #1717D9
- Acid Green: #C6FF00 #0A0A0A
- Orange Signal: #FF6A00 #1717CF
- Hot Pink: #FFF000 #FF3E94

The first colour is the background; the second is the bars. Exactly these two flat colours: no other colours, shades, gradients or transparency.

HOW THE PICTURE IS MADE
- The picture comes only from bar thickness. Each bar widens where the subject is dark and narrows where it is light, smoothly and symmetrically around its fixed centre line.
- The thickest bars still leave a small gap to their neighbours. The thinnest bars are clearly visible lines, never hairlines.
- Every bar keeps the same centre and spacing from top to bottom. Bars never bend, tilt, wave, break into dashes, overlap or change spacing.
- Light parts of the image are thin bars on lots of background; dark parts are thick bars with narrow gaps. From a distance it reads as a photograph; close up it is only bars.
- Bar edges are smooth and clean, never frayed, torn, splintered or beaded. Nothing sits between the bars: no specks, fragments or stray marks.
- Fine detail such as eyelashes, hair, fur or texture is simplified into the bars' widths. Never draw it on, between or across the bars.

SUBJECT
- Show the subject as a real photographic scene, portrait, object or landscape with natural light and shadow, translated into bar thickness. Choose one strong, simple subject from the content and make it large.
- Never draw icons, symbols, outlines, diagrams, charts or user-interface elements, even if the topic is technical: show a real-world scene or object instead.
- Nothing exists apart from the bars. If the bars were removed, only the flat background colour would remain.

RENDERING
Crisp, clean vector edges. No blur, smudges, halos, grain, noise, texture or moiré. One full-bleed image with no panels, borders or text. Keep the subject readable at thumbnail size and away from the very edges, as themes may crop the image.

STYLE GUIDE
Match the style guide's bar count, spacing and thickness range. Don't copy its subjects or colours; apply the same construction to the new subject in this image's colour pair. These written rules win over any imperfections in the guide.
PROMPT;
	}
}
