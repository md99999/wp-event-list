<?php
/**
 * The User Guide admin page: reads USER.md from the plugin folder and turns
 * the small subset of Markdown it uses into HTML.
 *
 * Safety model:
 *  - The file path is fixed (WPEL_DIR . 'USER.md'); no request value reaches it.
 *    Symlinks, files over MAX_BYTES and invalid UTF-8 are refused.
 *  - Every piece of text is HTML-escaped BEFORE any Markdown is applied, so the
 *    only tags in the output are the ones this class writes. Raw HTML in the
 *    file is shown as text, never rendered.
 *  - Links are kept only for in-page anchors (#section) and strict https URLs
 *    (opened in a new tab with rel="noopener noreferrer"). Anything else,
 *    such as javascript:, data:, relative file links or mailto:, is shown as
 *    plain text.
 *  - The view passes the result through wp_kses() with allowed_html() as a
 *    second, independent layer.
 *
 * This class only reads; it changes nothing.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Guide {

	/** The guide file, relative to the plugin folder. Fixed. */
	const FILE = 'USER.md';

	/** Largest guide file that will be read (256 KB). */
	const MAX_BYTES = 262144;

	/** Longest single line considered (characters); longer lines are refused as a whole file. */
	const MAX_LINE = 20000;

	/**
	 * The rendered guide, or '' when the file is missing or refused.
	 *
	 * @return string HTML built only from escaped text and this class's own tags.
	 */
	public static function html() {
		if ( true !== WPEL_Access::check( WPEL_DB::CAP ) ) {
			return '';
		}
		$md = self::load( WPEL_DIR . self::FILE );
		return '' === $md ? '' : self::render( $md );
	}

	/**
	 * Read a guide file safely.
	 *
	 * @param string $path Absolute path. Callers pass a fixed path only.
	 * @return string The Markdown, with Unix line endings and no BOM, or '' if refused.
	 */
	public static function load( $path ) {
		$path = (string) $path;
		if ( '' === $path || false !== strpos( $path, "\0" ) || is_link( $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return '';
		}
		$size = filesize( $path );
		if ( false === $size || $size < 1 || $size > self::MAX_BYTES ) {
			return '';
		}
		$md = file_get_contents( $path, false, null, 0, self::MAX_BYTES + 1 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local, fixed path.
		if ( ! is_string( $md ) || strlen( $md ) > self::MAX_BYTES || 1 !== preg_match( '//u', $md ) ) {
			return '';
		}
		if ( 0 === strncmp( $md, "\xEF\xBB\xBF", 3 ) ) {
			$md = substr( $md, 3 );
		}
		$md = str_replace( array( "\r\n", "\r" ), "\n", $md );
		// Control characters other than tab and newline are never legitimate in the guide.
		$md = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $md );
		foreach ( explode( "\n", $md ) as $line ) {
			if ( strlen( $line ) > self::MAX_LINE ) {
				return '';
			}
		}
		return $md;
	}

	/**
	 * Tags and attributes the rendered guide may contain, for wp_kses().
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$id = array( 'id' => true );
		return array(
			'h1'         => $id,
			'h2'         => $id,
			'h3'         => $id,
			'h4'         => $id,
			'h5'         => $id,
			'h6'         => $id,
			'p'          => array(),
			'ul'         => array(),
			'ol'         => array( 'start' => true ),
			'li'         => array(),
			'strong'     => array(),
			'em'         => array(),
			'code'       => array(),
			'pre'        => array(),
			'blockquote' => array(),
			'hr'         => array(),
			'div'        => array( 'class' => true ),
			'table'      => array( 'class' => true ),
			'thead'      => array(),
			'tbody'      => array(),
			'tr'         => array(),
			'th'         => array( 'scope' => true, 'class' => true ),
			'td'         => array( 'class' => true ),
			'a'          => array( 'href' => true, 'target' => true, 'rel' => true ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Block level.
	 * ------------------------------------------------------------------ */

	/**
	 * Convert Markdown to HTML.
	 *
	 * Supports: ATX headings (# to ######), paragraphs, bullet and numbered
	 * lists (nested by indentation), pipe tables, blockquotes, fenced code
	 * blocks, horizontal rules, and inline code, bold, italic and links.
	 *
	 * @param string $md Markdown.
	 * @return string HTML.
	 */
	public static function render( $md ) {
		$lines = explode( "\n", (string) $md );
		$count = count( $lines );
		$out   = array();
		$para  = array();
		$slugs = array();
		$i     = 0;

		$flush = function () use ( &$para, &$out ) {
			if ( $para ) {
				$out[] = '<p>' . self::inline( implode( ' ', array_map( 'trim', $para ) ) ) . '</p>';
				$para  = array();
			}
		};

		while ( $i < $count ) {
			$line = $lines[ $i ];

			if ( '' === trim( $line ) ) {
				$flush();
				$i++;
				continue;
			}

			// Fenced code block.
			if ( preg_match( '/^\s*```/', $line ) ) {
				$flush();
				$code = array();
				$i++;
				while ( $i < $count && ! preg_match( '/^\s*```\s*$/', $lines[ $i ] ) ) {
					$code[] = $lines[ $i ];
					$i++;
				}
				$i++; // Closing fence (or end of file).
				$out[] = '<pre><code>' . self::esc( implode( "\n", $code ) ) . '</code></pre>';
				continue;
			}

			// Heading.
			if ( preg_match( '/^(#{1,6})\s+(.+?)\s*#*\s*$/', $line, $m ) ) {
				$flush();
				$level = strlen( $m[1] );
				$slug  = self::slug( $m[2], $slugs );
				$out[] = sprintf( '<h%1$d id="%2$s">%3$s</h%1$d>', $level, self::esc( $slug ), self::inline( $m[2] ) );
				$i++;
				continue;
			}

			// Horizontal rule.
			if ( preg_match( '/^\s*(-{3,}|\*{3,}|_{3,})\s*$/', $line ) ) {
				$flush();
				$out[] = '<hr>';
				$i++;
				continue;
			}

			// Blockquote: consecutive "> " lines become one quote; blank "> " lines split paragraphs.
			if ( preg_match( '/^\s*>/', $line ) ) {
				$flush();
				$quote = array();
				while ( $i < $count && preg_match( '/^\s*>\s?(.*)$/', $lines[ $i ], $q ) ) {
					$quote[] = $q[1];
					$i++;
				}
				$paras = array_filter( array_map( 'trim', explode( "\n\n", implode( "\n", $quote ) ) ), 'strlen' );
				$html  = '';
				foreach ( $paras as $p ) {
					$html .= '<p>' . self::inline( preg_replace( '/\s*\n\s*/', ' ', $p ) ) . '</p>';
				}
				$out[] = '<blockquote>' . $html . '</blockquote>';
				continue;
			}

			// Table: a header row followed by a separator row.
			if ( self::is_row( $line ) && $i + 1 < $count && self::is_separator( $lines[ $i + 1 ] ) ) {
				$flush();
				$head  = self::cells( $line );
				$align = array_map(
					function ( $c ) {
						return ( ':' === substr( $c, 0, 1 ) && ':' === substr( $c, -1 ) ) ? 'center' : '';
					},
					self::cells( $lines[ $i + 1 ] )
				);
				$i    += 2;
				$rows = array();
				while ( $i < $count && self::is_row( $lines[ $i ] ) ) {
					$rows[] = self::cells( $lines[ $i ] );
					$i++;
				}
				$out[] = self::table( $head, $rows, $align );
				continue;
			}

			// List.
			if ( self::list_marker( $line ) ) {
				$flush();
				$block = array();
				while ( $i < $count ) {
					$l = $lines[ $i ];
					if ( '' === trim( $l ) ) {
						// A blank line ends the list unless the next line carries on with it.
						if ( $i + 1 < $count && ( self::list_marker( $lines[ $i + 1 ] ) || preg_match( '/^\s{2,}\S/', $lines[ $i + 1 ] ) ) ) {
							$i++;
							continue;
						}
						break;
					}
					if ( ! self::list_marker( $l ) && ! preg_match( '/^\s+\S/', $l ) ) {
						break;
					}
					$block[] = $l;
					$i++;
				}
				$out[] = self::render_list( $block );
				continue;
			}

			$para[] = $line;
			$i++;
		}
		$flush();

		return implode( "\n", $out ) . "\n";
	}

	/**
	 * Is this a list item line? Returns [ indent, 'ul'|'ol', number, text ] or null.
	 *
	 * @param string $line Line.
	 * @return array|null
	 */
	private static function list_marker( $line ) {
		if ( preg_match( '/^( *)([-*+])\s+(.*)$/', $line, $m ) ) {
			return array( strlen( $m[1] ), 'ul', 1, $m[3] );
		}
		if ( preg_match( '/^( *)(\d{1,4})[.)]\s+(.*)$/', $line, $m ) ) {
			return array( strlen( $m[1] ), 'ol', (int) $m[2], $m[3] );
		}
		return null;
	}

	/**
	 * Render a block of list lines, nesting deeper-indented items.
	 *
	 * @param string[] $block Lines (no blank lines).
	 * @param int      $depth Nesting depth, capped to stop runaway recursion.
	 * @return string
	 */
	private static function render_list( array $block, $depth = 0 ) {
		$first = self::list_marker( $block[0] );
		if ( ! $first || $depth > 6 ) {
			return '<p>' . self::inline( implode( ' ', array_map( 'trim', $block ) ) ) . '</p>';
		}
		$base  = $first[0];
		$type  = $first[1];
		$items = array(); // Each: [ text lines, child lines ].
		foreach ( $block as $l ) {
			$mk = self::list_marker( $l );
			if ( $mk && $mk[0] <= $base ) {
				$items[] = array( array( $mk[3] ), array() );
				continue;
			}
			if ( ! $items ) {
				$items[] = array( array(), array() );
			}
			$last = count( $items ) - 1;
			if ( $mk || $items[ $last ][1] ) {
				$items[ $last ][1][] = $l; // Nested list (and anything after it in this item).
			} else {
				$items[ $last ][0][] = trim( $l ); // Continuation of the item's text.
			}
		}
		$start = ( 'ol' === $type && 1 !== $first[2] ) ? sprintf( ' start="%d"', $first[2] ) : '';
		$html  = '<' . $type . $start . '>';
		foreach ( $items as $it ) {
			$html .= '<li>' . self::inline( implode( ' ', $it[0] ) );
			if ( $it[1] ) {
				$html .= self::render_list( self::dedent( $it[1] ), $depth + 1 );
			}
			$html .= '</li>';
		}
		return $html . '</' . $type . '>';
	}

	/**
	 * Remove the common leading indentation from lines.
	 *
	 * @param string[] $lines Lines.
	 * @return string[]
	 */
	private static function dedent( array $lines ) {
		$min = PHP_INT_MAX;
		foreach ( $lines as $l ) {
			$min = min( $min, strlen( $l ) - strlen( ltrim( $l, ' ' ) ) );
		}
		return array_map(
			function ( $l ) use ( $min ) {
				return (string) substr( $l, $min );
			},
			$lines
		);
	}

	/** @param string $line Line. */
	private static function is_row( $line ) {
		return 1 === preg_match( '/^\s*\|.*\|\s*$/', $line );
	}

	/** @param string $line Line. */
	private static function is_separator( $line ) {
		return 1 === preg_match( '/^\s*\|(\s*:?-+:?\s*\|)+\s*$/', $line );
	}

	/**
	 * Split a table row into raw cell texts. A pipe inside `code` stays in the cell.
	 *
	 * @param string $line Row.
	 * @return string[]
	 */
	private static function cells( $line ) {
		$line  = trim( $line );
		$line  = substr( $line, 1, -1 );
		$cells = array();
		$cur   = '';
		$code  = false;
		$len   = strlen( $line );
		for ( $k = 0; $k < $len; $k++ ) {
			$ch = $line[ $k ];
			if ( '`' === $ch ) {
				$code = ! $code;
			}
			if ( '|' === $ch && ! $code ) {
				$cells[] = trim( $cur );
				$cur     = '';
				continue;
			}
			$cur .= $ch;
		}
		$cells[] = trim( $cur );
		return $cells;
	}

	/**
	 * Build a table. Rows are padded or cut to the header's width.
	 *
	 * @param string[]   $head Header cells.
	 * @param string[][] $rows  Body rows.
	 * @param string[]   $align Per column: 'center' or ''.
	 * @return string
	 */
	private static function table( array $head, array $rows, array $align = array() ) {
		$n    = count( $head );
		$html = '<div class="wpel-guide-table"><table class="widefat striped"><thead><tr>';
		foreach ( $head as $k => $h ) {
			$html .= '<th scope="col"' . self::align_class( $align, $k ) . '>' . self::inline( $h ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$r     = array_slice( array_pad( $r, $n, '' ), 0, $n );
			$html .= '<tr>';
			foreach ( $r as $k => $c ) {
				$html .= '<td' . self::align_class( $align, $k ) . '>' . self::inline( $c ) . '</td>';
			}
			$html .= '</tr>';
		}
		return $html . '</tbody></table></div>';
	}

	/**
	 * Fixed class attribute for a centred column, or ''.
	 *
	 * @param string[] $align Per-column alignment.
	 * @param int      $k     Column index.
	 * @return string
	 */
	private static function align_class( array $align, $k ) {
		return ( isset( $align[ $k ] ) && 'center' === $align[ $k ] ) ? ' class="wpel-c"' : '';
	}

	/* ---------------------------------------------------------------------
	 * Inline level.
	 * ------------------------------------------------------------------ */

	/**
	 * Escape text, then apply inline Markdown. Code spans are kept literal.
	 *
	 * @param string $text Raw text.
	 * @return string HTML.
	 */
	public static function inline( $text ) {
		$parts = preg_split( '/(`[^`]+`)/', (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			return self::esc( $text );
		}
		$html = '';
		foreach ( $parts as $k => $part ) {
			if ( 1 === $k % 2 ) {
				$html .= '<code>' . self::esc( substr( $part, 1, -1 ) ) . '</code>';
			} else {
				$html .= self::format( self::esc( $part ) );
			}
		}
		return $html;
	}

	/**
	 * Links, bold and italic, applied to ALREADY-ESCAPED text.
	 *
	 * @param string $s Escaped text.
	 * @return string
	 */
	private static function format( $s ) {
		$s = (string) preg_replace_callback(
			'/\[([^\[\]]+)\]\(([^()\s]+)\)/',
			function ( $m ) {
				$label = $m[1];
				$href  = html_entity_decode( $m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$safe  = self::safe_href( $href );
				if ( '' === $safe ) {
					return $label; // Not a link we allow: keep the words only.
				}
				if ( '#' === $safe[0] ) {
					return '<a href="' . self::esc( $safe ) . '">' . $label . '</a>';
				}
				return '<a href="' . self::esc( $safe ) . '" target="_blank" rel="noopener noreferrer">' . $label . '</a>';
			},
			$s
		);
		$s = (string) preg_replace( '/\*\*(?=\S)(.+?)(?<=\S)\*\*/', '<strong>$1</strong>', $s );
		$s = (string) preg_replace( '/(?<![\*\w])\*(?=\S)([^*]+?)(?<=\S)\*(?![\*\w])/', '<em>$1</em>', $s );
		$s = (string) preg_replace( '/(?<![\w_])_(?=\S)([^_]+?)(?<=\S)_(?![\w_])/', '<em>$1</em>', $s );
		return $s;
	}

	/**
	 * Return the href if it is an allowed link, else ''.
	 *
	 * Allowed: an in-page anchor of lowercase letters, digits and hyphens, or an
	 * https URL with a plain host and a conservative path, and no credentials.
	 *
	 * @param string $href Unescaped href.
	 * @return string
	 */
	public static function safe_href( $href ) {
		$href = (string) $href;
		if ( strlen( $href ) > 2048 ) {
			return '';
		}
		if ( 1 === preg_match( '/^#[a-z0-9][a-z0-9-]{0,199}$/', $href ) ) {
			return $href;
		}
		if ( 1 === preg_match( '#^https://[A-Za-z0-9](?:[A-Za-z0-9-]{0,62}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,62}[A-Za-z0-9])?)+(?:/[A-Za-z0-9._~%/+-]*)?(?:\?[A-Za-z0-9._~%=&+-]*)?(?:\#[A-Za-z0-9._~-]*)?$#', $href ) ) {
			return $href;
		}
		return '';
	}

	/**
	 * GitHub-style heading anchor, unique within the page.
	 *
	 * @param string $text  Heading Markdown.
	 * @param array  $seen  Slugs used so far (by reference).
	 * @return string
	 */
	public static function slug( $text, array &$seen ) {
		$t = preg_replace( '/\[([^\]]*)\]\([^)]*\)/', '$1', (string) $text ); // Link labels only.
		$t = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $t, 'UTF-8' ) : strtolower( (string) $t );
		$t = (string) preg_replace( '/[^\p{L}\p{N} _-]/u', '', $t );
		$t = str_replace( ' ', '-', trim( $t ) );
		$t = (string) preg_replace( '/[^a-z0-9_-]/', '', $t ); // ASCII only in ids.
		if ( '' === $t ) {
			$t = 'section';
		}
		$t    = substr( $t, 0, 190 );
		$base = $t;
		$n    = 0;
		while ( isset( $seen[ $t ] ) ) {
			$n++;
			$t = $base . '-' . $n;
		}
		$seen[ $t ] = true;
		return $t;
	}

	/**
	 * HTML-escape text for both element content and attributes.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function esc( $s ) {
		return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
	}
}
