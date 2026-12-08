<?php
/**
 * A Regélő oldalai a WordPress oldaltérképében: /tortenetek, a kategóriák és
 * az olvasható mesék.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Regelo_Sitemaps_Provider extends WP_Sitemaps_Provider {

	public function __construct() {
		$this->name        = 'regelo';
		$this->object_type = 'regelo';
	}

	public function get_url_list( $page_num, $object_subtype = '' ) {
		if ( 1 !== (int) $page_num ) {
			return array();
		}
		$routes  = regelo_routes();
		$lastmod = gmdate( 'c', (int) @filemtime( plugin_dir_path( REGELO_FILE ) . 'app/routes.json' ) );
		$urls    = array(
			array(
				'loc'     => regelo_url( 'tortenetek' ),
				'lastmod' => $lastmod,
			),
		);
		$used_cats = array();
		foreach ( $routes['mesek'] as $id => $mese ) {
			if ( empty( $mese['olvashato'] ) ) {
				continue;
			}
			$urls[] = array(
				'loc'     => regelo_url( 'tortenetek/' . $id ),
				'lastmod' => $lastmod,
			);
			$used_cats[ $mese['kategoria'] ] = true;
		}
		foreach ( array_keys( $routes['kategoriak'] ) as $cat ) {
			if ( isset( $used_cats[ $cat ] ) ) {
				$urls[] = array(
					'loc'     => regelo_url( 'tortenetek/kategoria/' . $cat ),
					'lastmod' => $lastmod,
				);
			}
		}
		return $urls;
	}

	public function get_max_num_pages( $object_subtype = '' ) {
		return 1;
	}
}
