<?php
namespace GatedDownloadLinks;

defined( 'ABSPATH' ) || exit;

/**
 * The link to the author's website in the "About this plugin" part of the Settings screen.
 * It is a plain link: nothing is sent anywhere.
 */
class Promo {

	const UTM_SOURCE = 'gated-download-links';

	/**
	 * @return array{label: string, description: string, url: string}
	 */
	public static function about_link(): array {
		return array(
			'label'       => 'Miraqceed',
			/* translators: ja: このプラグインについて */
			'description' => __( 'About this plugin', 'miraqceed-gated-download-links' ),
			'url'         => add_query_arg(
				array(
					'utm_source'   => self::UTM_SOURCE,
					'utm_medium'   => 'plugin',
					'utm_campaign' => 'about',
				),
				'https://miraqceed.com/'
			),
		);
	}
}
