<?php
namespace Lorca\AgentReady;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Every text and JSON file the plugin publishes. No client wording lives here. */
class Outputs {

	const JSON = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT;

	private static function numbered( $items ) {
		$out = '';
		$i   = 0;
		foreach ( array_filter( $items, 'strlen' ) as $t ) {
			$out .= ( ++$i ) . '. ' . $t . "\n";
		}
		return $out;
	}

	private static function contact_lines() {
		$out = '';
		foreach ( Settings::get()['contact'] as $r ) {
			$out .= '- ' . $r['label'] . ': ' . $r['value'] . "\n";
		}
		return $out;
	}

	public static function contact_block() {
		$lines = self::contact_lines();
		if ( Env::on( 'agents_md' ) ) {
			$lines .= '- Agent guide: ' . home_url( '/agents.md' ) . "\n";
		}
		return $lines ? "---\n\n## Contact\n\n" . $lines : '';
	}

	private static function ils() {
		return Env::woo() && 'ILS' === get_woocommerce_currency() && 2 === wc_get_price_decimals();
	}

	public static function skill_path() {
		return '/.well-known/agent-skills/' . Settings::get()['skill_slug'] . '/SKILL.md';
	}

	public static function agents_md() {
		$s   = Settings::get();
		$api = Env::on( 'api_docs' ) ? Env::api_mode() : '';
		$md  = '# ' . $s['name'] . " – Guide for AI agents\n\n> " . $s['tagline'] . "\n\n";
		if ( $s['use_cases'] ) {
			$md .= "## When to use this site\n\n";
			foreach ( $s['use_cases'] as $r ) {
				$md .= '- **' . $r['label'] . '**: ' . $r['url'] . "\n";
			}
			$md .= "\n";
		}
		if ( '' !== $s['not_for'] ) {
			$md .= 'Do **not** use this site for: ' . $s['not_for'] . "\n\n";
		}
		$pages = '';
		if ( Env::on( 'md_urls' ) ) {
			$pages = ( Env::woo() ? 'Every page and product has' : 'Every page has' ) . ' a clean Markdown version: add `.md` to the URL (home: /index.md)'
				. ( Env::on( 'negotiation' ) ? ' or send `Accept: text/markdown`' : '' ) . '.';
		}
		$how = self::numbered(
			array(
				$pages,
				'woo' === $api ? 'Search products (title, price, stock): `GET /wp-json/wc/store/v1/products?search={query}&per_page=5` – see [/docs/api](/docs/api).' : '',
				$s['action_hint'],
				'' !== $s['languages'] ? 'Languages: ' . $s['languages'] : '',
			)
		);
		if ( $how ) {
			$md .= "## How to help a user\n\n" . $how . "\n";
		}
		if ( $s['contact'] ) {
			$md .= "## Contact\n\n" . self::contact_lines() . "\n";
		}
		if ( '' !== $s['limits'] ) {
			$md .= "## Limitations\n\n" . $s['limits'] . "\n\n";
		}
		$md .= "## Resources\n\n";
		if ( Env::on( 'llms_txt' ) ) {
			$md .= "- [llms.txt – site index](/llms.txt)\n";
		}
		$md .= '- [Sitemap](' . Env::sitemap() . ")\n";
		if ( Env::on( 'skill' ) ) {
			$md .= '- [Agent skill](' . self::skill_path() . ")\n";
		}
		if ( $api ) {
			$md .= "- [API documentation](/docs/api)\n";
		}
		return (string) apply_filters( 'agent_ready_agents_md', $md );
	}

	public static function skill_md() {
		$s     = Settings::get();
		$api   = Env::on( 'api_docs' ) ? Env::api_mode() : '';
		$guide = array_filter( array( Env::on( 'agents_md' ) ? '/agents.md' : '', Env::on( 'llms_txt' ) ? '/llms.txt' : '' ) );
		$read  = $guide ? 'Read ' . ( 2 === count( $guide ) ? '/agents.md (or /llms.txt for the full page index)' : reset( $guide ) ) . '.' : '';
		$pages = Env::on( 'md_urls' ) ? 'Fetch any page' . ( Env::woo() ? ' or product' : '' ) . ' as Markdown by adding `.md` to its URL (home: /index.md).' : '';
		if ( 'woo' === $api ) {
			$minor = self::ils() ? 'Prices are in minor units (agorot): divide by 100.' : 'Prices are in minor units: divide by 10^`currency_minor_unit`.';
			$steps = array( $read, 'Search products: GET /wp-json/wc/store/v1/products?search=<query>&per_page=5 (public, read-only). ' . $minor, $pages, $s['action_hint'] );
		} else {
			$steps = array( $read, $pages, 'rest' === $api ? 'Search: GET /wp-json/wp/v2/search?search=<query>&per_page=5 (public, read-only).' : '', $s['action_hint'] );
		}
		$md  = "---\nname: " . $s['skill_slug'] . "\ndescription: " . $s['skill_desc'] . "\n---\n\n";
		$md .= '# ' . $s['name'] . "\n\n" . ( '' !== $s['tagline'] ? $s['tagline'] . "\n\n" : '' ) . "## Steps\n\n" . self::numbered( $steps );
		if ( $s['contact'] ) {
			$md .= "\n## Facts\n\n" . self::contact_lines();
		}
		if ( '' !== $s['limits'] ) {
			$md .= "\n## Limits\n\n" . $s['limits'] . "\n";
		}
		return (string) apply_filters( 'agent_ready_skill_md', $md );
	}

	public static function skills_index() {
		$s = Settings::get();
		return wp_json_encode(
			array(
				'$schema' => 'https://schemas.agentskills.io/discovery/0.2.0/schema.json',
				'skills'  => array(
					array(
						'name'        => $s['skill_slug'],
						'type'        => 'skill-md',
						'description' => $s['skill_desc'],
						'url'         => self::skill_path(),
						'digest'      => 'sha256:' . hash( 'sha256', self::skill_md() ),
					),
				),
			),
			self::JSON
		);
	}

	public static function ai_catalog() {
		$s    = Settings::get();
		$host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$list = array();
		$add  = function ( $name, $display, $type, $url, $desc ) use ( $host, $s, &$list ) {
			$list[] = array(
				'identifier'            => "urn:air:{$host}:site:{$name}",
				'displayName'           => $display,
				'description'           => $desc,
				'type'                  => $type,
				'url'                   => home_url( $url ),
				'representativeQueries' => $s['queries'],
			);
		};
		if ( Env::on( 'agents_md' ) ) {
			$add( 'agent-guide', 'Agent guide', 'text/markdown', '/agents.md', 'When and how AI agents should use this site.' );
		}
		if ( Env::on( 'llms_txt' ) ) {
			$add( 'llms', 'llms.txt index', 'text/plain', '/llms.txt', Env::woo() && ! Env::on( 'llms' ) ? 'Index of the pages and products of the site.' : 'Index of the main pages of the site.' );
		}
		if ( Env::on( 'skill' ) ) {
			$add( 'skill', 'Agent skill', 'text/markdown', self::skill_path(), $s['skill_desc'] );
		}
		if ( Env::on( 'api_docs' ) ) {
			if ( 'woo' === Env::api_mode() ) {
				$add( 'api', 'Public read-only product API', 'application/linkset+json', '/.well-known/api-catalog', 'WooCommerce Store API – product search, prices and stock (read-only).' );
			} else {
				$add( 'api', 'Public read-only API', 'application/linkset+json', '/.well-known/api-catalog', 'WordPress REST API for public content.' );
			}
			if ( Env::schema_api() ) {
				$add( 'schema', 'Structured data feed', 'application/json', Env::schema_api(), 'Schema.org data of the site, collected by Yoast SEO (read-only).' );
			}
		}
		$cat = array(
			'specVersion' => '1.0',
			'host'        => array(
				'displayName' => $s['name'],
				'identifier'  => $host,
				'url'         => home_url( '/' ),
			),
			'entries'     => $list,
		);
		return wp_json_encode( apply_filters( 'agent_ready_ai_catalog', $cat ), self::JSON );
	}

	private static function api_base() {
		return home_url( 'woo' === Env::api_mode() ? '/wp-json/wc/store/v1' : '/wp-json/wp/v2' );
	}

	public static function api_doc() {
		$base = self::api_base();
		$see  = array_filter( array( Env::on( 'agents_md' ) ? '[/agents.md](/agents.md)' : '', Env::on( 'llms_txt' ) ? '[/llms.txt](/llms.txt)' : '' ) );
		$see  = $see ? "\n\nSee also: " . implode( ' · ', $see ) : '';
		$md_p = Env::on( 'md_urls' ) ? ' Each product has a `permalink`; add `.md` to it for a Markdown version.' : '';
		$md_r = Env::on( 'md_urls' ) ? "\n\nFor reading content, Markdown versions are simpler: append `.md` to any page URL." : '';
		if ( 'woo' === Env::api_mode() ) {
			$cur = self::ils() ? 'ILS, 2 → agorot' : get_woocommerce_currency() . ', ' . wc_get_price_decimals();
			return <<<MD
# Public read-only API

The site exposes the WooCommerce Store API for **public product data only** (search, prices, stock, categories). No authentication is needed for these GET endpoints. Agents must not use the cart or checkout endpoints: buying is done by the user on the product page. There is no API for orders, payments or customer accounts.

## Endpoints

| Purpose | Method & URL |
|---|---|
| Search products | `GET {$base}/products?search={query}&per_page=5` |
| One product by slug | `GET {$base}/products?slug={slug}` |
| In-stock products only | `GET {$base}/products?search={query}&stock_status=instock` |
| Product categories | `GET {$base}/products/categories?per_page=100` |
| Products in a category | `GET {$base}/products?category={category_id}&per_page=20` |

Responses are JSON. Prices (`prices.price`) are in minor units – divide by 10^`prices.currency_minor_unit` ({$cur}). Pagination: `page` parameter; totals in `X-WP-Total` / `X-WP-TotalPages` headers.{$md_p}{$see}
MD;
		}
		return <<<MD
# Public read-only API

The site exposes the standard WordPress REST API for **public, published content only**. No authentication is needed for these GET endpoints. There is no API for orders, appointments, customers or payments.

## Endpoints

| Purpose | Method & URL |
|---|---|
| Search the site | `GET {$base}/search?search={query}&per_page=5` |
| List pages | `GET {$base}/pages?per_page=20&_fields=id,link,title,excerpt` |
| One page by slug | `GET {$base}/pages?slug={slug}` |
| List articles | `GET {$base}/posts?per_page=20&_fields=id,link,title,excerpt,date` |

Responses are JSON. Pagination: `page` parameter; totals in `X-WP-Total` / `X-WP-TotalPages` headers.{$md_r}{$see}
MD;
	}

	public static function api_catalog() {
		$base = self::api_base() . '/';
		$set  = array(
			array(
				'anchor'       => $base,
				'service-desc' => array( array( 'href' => $base, 'type' => 'application/json' ) ),
				'service-doc'  => array( array( 'href' => home_url( '/docs/api' ), 'type' => 'text/markdown' ) ),
			),
		);
		if ( Env::schema_api() ) {
			$set[] = array(
				'anchor'      => home_url( Env::schema_api() ),
				'service-doc' => array( array( 'href' => 'https://developer.yoast.com/features/schema/', 'type' => 'text/html' ) ),
			);
		}
		return wp_json_encode( array( 'linkset' => $set ), self::JSON );
	}

	public static function not_found() {
		$md = "# 404 – הדף לא נמצא | Page not found\n\nThe requested URL does not exist on " . home_url( '/' ) . ".\n\n";
		if ( Env::on( 'md_urls' ) ) {
			$md .= "- [Home (Markdown)](/index.md)\n";
		}
		if ( Env::on( 'agents_md' ) ) {
			$md .= "- [Agent guide](/agents.md)\n";
		}
		if ( Env::on( 'llms_txt' ) ) {
			$md .= "- [Site index – llms.txt](/llms.txt)\n";
		}
		return $md . '- [Sitemap](' . Env::sitemap() . ")\n";
	}

	/** Site-wide Link relations; the per-page "alternate" link is added separately. */
	public static function link_header() {
		$l = array();
		if ( Env::on( 'llms_txt' ) ) {
			$l[] = '</llms.txt>; rel="describedby"; type="text/plain"';
		}
		if ( Env::on( 'agents_md' ) ) {
			$l[] = '</agents.md>; rel="help"; type="text/markdown"';
		}
		$l[] = '<' . Env::sitemap() . '>; rel="sitemap"';
		if ( Env::on( 'skill' ) ) {
			$l[] = '</.well-known/agent-skills/index.json>; rel="agent-skills"';
		}
		if ( Env::on( 'api_docs' ) ) {
			$l[] = '</.well-known/api-catalog>; rel="api-catalog"';
			$l[] = '</docs/api>; rel="service-doc"';
		}
		return implode( ', ', (array) apply_filters( 'agent_ready_link_header', $l ) );
	}

	public static function schema_node() {
		$s    = Settings::get();
		$c    = $s['schema'];
		$desc = '' !== $c['description'] ? $c['description'] : $s['tagline'];
		$n    = array(
			'@context'    => 'https://schema.org',
			'@id'         => $c['id'],
			'name'        => $c['name'],
			'url'         => home_url( '/' ),
			'image'       => $c['image'],
			'@type'       => 1 === count( $c['type'] ) ? $c['type'][0] : $c['type'],
			'description' => $desc,
			'telephone'   => $c['telephone'],
		);
		$a = array_filter(
			array(
				'streetAddress'   => $c['address']['street'],
				'addressLocality' => $c['address']['city'],
				'postalCode'      => $c['address']['postal'],
				'addressCountry'  => $c['address']['country'],
			),
			'strlen'
		);
		if ( $a ) {
			$n['address'] = array( '@type' => 'PostalAddress' ) + $a;
		}
		if ( '' !== $c['geo']['lat'] && '' !== $c['geo']['lng'] ) {
			$n['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $c['geo']['lat'],
				'longitude' => (float) $c['geo']['lng'],
			);
		}
		$n['hasMap'] = $c['has_map'];
		foreach ( $c['hours'] as $h ) {
			$n['openingHoursSpecification'][] = array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => 1 === count( $h['days'] ) ? $h['days'][0] : $h['days'],
				'opens'     => $h['opens'],
				'closes'    => $h['closes'],
			);
		}
		$n['sameAs'] = $c['same_as'];
		$n           = array_filter(
			$n,
			function ( $v ) {
				return '' !== $v && array() !== $v;
			}
		);
		return apply_filters( 'agent_ready_schema_node', array_merge( $n, $c['extra'] ) );
	}

	/** Safe inside a <script> element. */
	public static function js( $v ) {
		return wp_json_encode( $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG );
	}

	public static function schema_script() {
		return Env::on( 'schema' ) ? '<script type="application/ld+json" id="ar-store-schema">' . self::js( self::schema_node() ) . '</script>' . "\n" : '';
	}

	public static function webmcp_script() {
		$info_on   = Env::on( 'webmcp_info' );
		$search_on = Env::on( 'webmcp_search' );
		if ( ! $info_on && ! $search_on ) {
			return '';
		}
		$s    = Settings::get();
		$w    = $s['webmcp'];
		$woo  = 'woo' === Env::api_mode();
		$info = array(
			'name'      => $s['name'],
			'about'     => $s['tagline'],
			'languages' => $s['languages'],
		);
		if ( Env::on( 'agents_md' ) ) {
			$info['agent_guide'] = home_url( '/agents.md' );
		}
		$info  = array_merge( array_filter( $info, 'strlen' ), array_column( $s['contact'], 'value', 'label' ) );
		$tools = array();
		if ( $info_on ) {
			$tools['info'] = array(
				'name'        => $w['info_name'] ? $w['info_name'] : ( $woo ? 'get_store_info' : 'get_site_info' ),
				'description' => $w['info_desc'] ? $w['info_desc'] : 'Returns the site owner details: what it offers, contact details and languages. Read-only.',
			);
		}
		if ( $search_on ) {
			$tools['search'] = array(
				'name'        => $w['search_name'] ? $w['search_name'] : ( $woo ? 'search_products' : 'search_site' ),
				'description' => $w['search_desc'] ? $w['search_desc'] : ( $woo
					? 'Search products in the online shop. Returns name, price, stock and URL. Read-only; buying is done by the user on the product page.'
					: 'Search public pages and posts on this site. Returns titles and URLs. Read-only.' ),
				'param'       => $woo ? 'Product name or search terms' : 'Search terms',
			);
		}
		$cfg = array(
			'info'  => apply_filters( 'agent_ready_webmcp_info', $info ),
			'tools' => $tools,
			'woo'   => $woo,
			'ils'   => $woo && self::ils(),
			'md'    => Env::on( 'md_urls' ),
			'api'   => $search_on ? rest_url( $woo ? 'wc/store/v1/products' : 'wp/v2/search' ) : '',
		);
		return '<script id="ar-webmcp">(function(){var c=' . self::js( $cfg ) . ';' . trim( (string) file_get_contents( dirname( __DIR__ ) . '/assets/webmcp.js' ) ) . '})();</script>' . "\n";
	}

	/** Resolves a public path to array( body, type, extra headers ), or null. */
	public static function resolve( $path ) {
		$md = 'text/markdown';
		switch ( $path ) {
			case '/agents.md':
			case '/llms.md':
				return Env::on( 'agents_md' ) ? array( self::agents_md(), $md, array() ) : null;
			case '/llms.txt':
				return Env::on( 'llms' ) ? array( Llms::text(), 'text/plain', array() ) : null;
			case '/docs/api':
			case '/docs/api/':
				return Env::on( 'api_docs' ) ? array( self::api_doc(), $md, array() ) : null;
			case '/.well-known/api-catalog':
				return Env::on( 'api_docs' ) ? array( self::api_catalog(), 'application/linkset+json', array() ) : null;
			case '/.well-known/agent-skills/index.json':
			case '/.well-known/skills/index.json':
				return Env::on( 'skill' ) ? array( self::skills_index(), 'application/json', array() ) : null;
			case '/.well-known/ai-catalog.json':
			case '/.well-known/ard.json':
				return Env::on( 'ai_catalog' ) ? array( self::ai_catalog(), 'application/json', array() ) : null;
			case '/index.md':
				$body = Env::on( 'md_urls' ) ? Markdown::home() : null;
				return null === $body ? null : array( $body, $md, array( 'Link: <' . home_url( '/' ) . '>; rel="canonical"', 'X-Robots-Tag: noindex' ) );
		}
		if ( Env::on( 'skill' ) && self::skill_path() === $path ) {
			return array( self::skill_md(), $md, array() );
		}
		if ( Env::on( 'md_urls' ) && preg_match( '#^(/.+)\.md$#u', $path, $m ) ) {
			$id = url_to_postid( home_url( $m[1] . '/' ) );
			$id = $id ? $id : url_to_postid( home_url( $m[1] ) );
			if ( Markdown::allowed( $id ) ) {
				return array( Markdown::post( $id ), $md, array( 'Link: <' . get_permalink( $id ) . '>; rel="canonical"', 'X-Robots-Tag: noindex' ) );
			}
		}
		return null;
	}
}
