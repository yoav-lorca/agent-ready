<?php
namespace Lorca\AgentReady;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** HTML → Markdown, and the Markdown twin of a page, post or product. */
class Markdown {

	/**
	 * Removes page-builder shortcodes that were left in the HTML. Runs BEFORE links are
	 * converted, so "[English text](url)" is never mistaken for a shortcode, and keeps
	 * ordinary bracketed text such as "[Deluxe Edition]".
	 */
	public static function strip_shortcodes( $html ) {
		if ( preg_match_all( '#\[/([a-z][a-z0-9_\-]*)\]#i', $html, $m ) ) {
			foreach ( array_unique( $m[1] ) as $tag ) {
				$html = preg_replace( '#\[/?' . preg_quote( $tag, '#' ) . '(\s[^\]]*)?/?\]#i', '', $html );
			}
		}
		$html = preg_replace( '#\[[a-z][a-z0-9_\-]*\s+[a-z0-9_\-]+=[^\]]*\]#i', '', $html );
		return preg_replace( '#\[[a-z0-9]+(_[a-z0-9]+)+\s*/?\]#i', '', $html );
	}

	public static function from_html( $html ) {
		$html = preg_replace( '#<(script|style|noscript|iframe|form|svg)[^>]*>.*?</\1>#is', '', $html );
		$html = preg_replace( '#<!--.*?-->#s', '', $html );
		$html = self::strip_shortcodes( $html );

		for ( $i = 1; $i <= 6; $i++ ) {
			$html = preg_replace_callback(
				'#<h' . $i . '[^>]*>(.*?)</h' . $i . '>#is',
				function ( $m ) use ( $i ) {
					return "\n\n" . str_repeat( '#', min( $i + 1, 6 ) ) . ' ' . trim( wp_strip_all_tags( $m[1] ) ) . "\n\n";
				},
				$html
			);
		}
		$html = preg_replace_callback(
			'#<img[^>]*>#i',
			function ( $m ) {
				$src = preg_match( '#src=["\']([^"\']+)#i', $m[0], $s ) ? $s[1] : '';
				$alt = preg_match( '#alt=["\']([^"\']*)#i', $m[0], $a ) ? $a[1] : '';
				return ( $src && $alt ) ? '![' . $alt . '](' . $src . ')' : '';
			},
			$html
		);
		$html = preg_replace_callback(
			'#<a[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is',
			function ( $m ) {
				$text = trim( wp_strip_all_tags( $m[2] ) );
				return '' === $text ? '' : '[' . $text . '](' . $m[1] . ')';
			},
			$html
		);
		$html = preg_replace( '#<(strong|b)(?:\s[^>]*)?>(.*?)</\1>#is', '**$2**', $html );
		$html = preg_replace( '#<(em|i)(?:\s[^>]*)?>(.*?)</\1>#is', '*$2*', $html );
		$html = preg_replace( '#<li[^>]*>#i', "\n- ", $html );
		$html = preg_replace( '#<br\s*/?>#i', "  \n", $html );
		$html = preg_replace( '#</(p|div|ul|ol|blockquote|section|table|tr)>#i', "\n\n", $html );

		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( "/[ \t]+\n/", "\n", $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );
		return trim( $text );
	}

	private static function yaml( $v ) {
		return '"' . str_replace( array( '\\', '"', "\n" ), array( '\\\\', '\\"', ' ' ), $v ) . '"';
	}

	private static function description( $post ) {
		$keys = array(
			'Yoast'     => '_yoast_wpseo_metadesc',
			'AIOSEO'    => '_aioseo_description',
			'Rank Math' => 'rank_math_description',
		);
		$seo  = Env::seo();
		$desc = $seo ? (string) get_post_meta( $post->ID, $keys[ $seo ], true ) : '';
		if ( '' === $desc || preg_match( '/%%?[a-z_]+%/i', $desc ) ) {
			$src  = $post->post_excerpt && 'product' === $post->post_type ? $post->post_excerpt : $post->post_content;
			$desc = wp_trim_words( wp_strip_all_tags( strip_shortcodes( $src ) ), 35, '…' );
		}
		return $desc;
	}

	private static function product_facts( $post ) {
		$p = ( 'product' === $post->post_type && Env::woo() ) ? wc_get_product( $post ) : null;
		if ( ! $p ) {
			return '';
		}
		$out  = "## Product facts\n\n";
		$out .= '- Price: ' . html_entity_decode( wp_strip_all_tags( wc_price( wc_get_price_to_display( $p ) ) ), ENT_QUOTES, 'UTF-8' ) . "\n";
		$out .= '- In stock: ' . ( $p->is_in_stock() ? 'yes' : 'no' ) . "\n";
		if ( $p->get_sku() ) {
			$out .= '- SKU / barcode: ' . $p->get_sku() . "\n";
		}
		$cats = wp_get_post_terms( $p->get_id(), 'product_cat', array( 'fields' => 'names' ) );
		if ( $cats && ! is_wp_error( $cats ) ) {
			$out .= '- Categories: ' . html_entity_decode( implode( ', ', $cats ), ENT_QUOTES, 'UTF-8' ) . "\n";
		}
		return $out . "- Buy: open the product page (the user adds to cart and checks out).\n\n";
	}

	/** The language of this post: on a multilingual site it is not always the site's language. */
	private static function language( $post ) {
		$l = '';
		if ( function_exists( 'pll_get_post_language' ) ) {
			$l = (string) pll_get_post_language( $post->ID, 'locale' );
		} elseif ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$d = apply_filters( 'wpml_post_language_details', null, $post->ID );
			$l = is_array( $d ) ? (string) ( $d['locale'] ?? '' ) : '';
		}
		return '' !== $l ? str_replace( '_', '-', $l ) : get_bloginfo( 'language' );
	}

	/** Only public content: published, viewable, no password. */
	public static function allowed( $id ) {
		$ok = $id && 'publish' === get_post_status( $id ) && is_post_type_viewable( (string) get_post_type( $id ) ) && ! post_password_required( $id );
		return (bool) apply_filters( 'agent_ready_can_show_post', $ok, $id );
	}

	public static function post( $id ) {
		$post    = get_post( $id );
		$title   = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
		$content = apply_filters( 'the_content', $post->post_content );

		$md  = "---\n";
		$md .= 'title: ' . self::yaml( $title ) . "\n";
		$md .= 'url: ' . self::yaml( get_permalink( $post ) ) . "\n";
		$md .= 'description: ' . self::yaml( self::description( $post ) ) . "\n";
		$md .= 'lang: ' . self::yaml( self::language( $post ) ) . "\n";
		$md .= 'updated: ' . self::yaml( get_post_modified_time( 'c', false, $post ) ) . "\n";
		$md .= "---\n\n# " . $title . "\n\n";
		$md .= self::product_facts( $post );
		if ( 'product' === $post->post_type && $post->post_excerpt ) {
			$md .= self::from_html( apply_filters( 'the_content', $post->post_excerpt ) ) . "\n\n";
		}
		$md .= self::from_html( $content ) . "\n\n" . Outputs::contact_block();
		return (string) apply_filters( 'agent_ready_post_markdown', $md, $post );
	}

	/** Home page: the static front page, or a list of recent posts when there is none. */
	public static function home() {
		$front = (int) get_option( 'page_on_front' );
		if ( 'page' === get_option( 'show_on_front' ) && $front ) {
			return self::allowed( $front ) ? self::post( $front ) : null;
		}
		$md = '# ' . html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) . "\n\n";
		foreach ( get_posts( array( 'numberposts' => 20, 'has_password' => false ) ) as $p ) {
			$md .= '- [' . html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ) . '](' . self::url( $p->ID ) . ")\n";
		}
		return $md . "\n" . Outputs::contact_block();
	}

	public static function url( $id ) {
		if ( (int) get_option( 'page_on_front' ) === (int) $id ) {
			return home_url( '/index.md' );
		}
		return untrailingslashit( get_permalink( $id ) ) . '.md';
	}
}
