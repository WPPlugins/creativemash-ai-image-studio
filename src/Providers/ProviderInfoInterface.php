<?php
/**
 * What a provider tells the admin screens about itself: where to get a key, how, where its
 * prices and terms are. Providers connected with an API key implement this (AbstractProvider
 * gives empty defaults); WordPress AI does not, as it has no key here.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Providers;

defined( 'ABSPATH' ) || exit;

interface ProviderInfoInterface {

	/** One line saying what the provider does, shown on its card in Settings. */
	public function summary(): string;

	/** The provider's logo (shown small to label it, as WordPress's Connectors screen does), or ''. */
	public function logo_url(): string;

	/** Where an admin gets an API key, or ''. */
	public function key_url(): string;

	/** @return string[] Short steps for getting an API key. */
	public function key_steps(): array;

	/** The provider's published price list, linked from the model table, or ''. */
	public function pricing_url(): string;

	/** @return array<string, string> The provider's privacy and terms pages, label => URL. */
	public function policy_links(): array;

	/** One plain fact about how the provider uses API data, or ''. */
	public function privacy_note(): string;
}
