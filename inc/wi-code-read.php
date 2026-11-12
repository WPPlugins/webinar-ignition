<?php
/**
 * Code read: the agent reads this plugin's own source instead of a summary of it.
 *
 * WHY (Tobias 2026-11-10, measured): a keyword scan over the whole plugin takes 0.2 s, and only
 * the function BODY says what a function really does, who calls it and how to call it. A
 * documentation index (docblocks only) was measured to be able to name a function but never to
 * explain it, and it can never be executed. So there is no index anywhere: this tool opens the
 * real files and answers with real code.
 *
 * What it answers, in the host's language in the end:
 *   - "which function stores X" / "how is X checked"   -> definition + body
 *   - "who calls X"                                     -> call sites + enclosing function
 *   - "where is field X read"                           -> read sites per file (that is the
 *                                                          place a participant sees it)
 *   - "show me lines 400-460 of file Y"                 -> an exact range
 *
 * Read-only. It reads nothing outside this plugin, and it writes nothing at all.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Source search and reading for the AI doors (Mini, Studio, MCP).
 */
class WI_Code_Read {

	/** How many files a search may tokenize before it stops (protects the request). */
	const MAX_PARSE_FILES = 80;

	/** How many hits a search returns at most, whatever the caller asks. */
	const MAX_HITS = 20;

	/** How many characters one answer may carry in total. */
	const MAX_CHARS = 12000;

	/** How many characters one function body may carry when the caller asks for it. */
	const MAX_BODY_CHARS = 5000;

	/** @var string[]|null All PHP files of this plugin, relative => absolute. */
	private static $files = null;

	/** @var array<string,array> Parsed definitions per file path, one request only. */
	private static $parsed = array();

	/**
	 * Every PHP file of the plugin, without vendor/ (third-party code is not our source).
	 *
	 * @return array<string,string> Relative path => absolute path.
	 */
	public static function files() {
		if ( is_array( self::$files ) ) {
			return self::$files;
		}
		self::$files = array();
		if ( ! defined( 'WEBINARIGNITION_PATH' ) ) {
			return self::$files;
		}
		$root = trailingslashit( WEBINARIGNITION_PATH );
		foreach ( (array) glob( $root . '*.php' ) as $abs ) {
			self::add_file( $root, (string) $abs );
		}
		foreach ( array( 'inc', 'admin', 'templates' ) as $dir ) {
			$path = $root . $dir;
			if ( ! is_dir( $path ) ) {
				continue;
			}
			try {
				$it = new RecursiveIteratorIterator(
					new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS )
				);
				foreach ( $it as $file ) {
					if ( ! $file->isFile() ) {
						continue;
					}
					if ( '.php' !== substr( $file->getFilename(), -4 ) ) {
						continue;
					}
					self::add_file( $root, $file->getPathname() );
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		return self::$files;
	}

	/**
	 * Add one file, skipping vendor and the language/asset folders.
	 *
	 * @param string $root Plugin root with trailing slash.
	 * @param string $abs  Absolute path.
	 * @return void
	 */
	private static function add_file( $root, $abs ) {
		$rel = ltrim( str_replace( $root, '', $abs ), '/' );
		if ( '' === $rel || false !== strpos( $rel, '/vendor/' ) || 0 === strpos( $rel, 'vendor/' ) ) {
			return;
		}
		self::$files[ $rel ] = $abs;
	}

	/**
	 * Definitions of one file: every function and method with its line, char range, docblock.
	 *
	 * @param string $rel Relative path.
	 * @return array<int,array<string,mixed>>
	 */
	private static function defs( $rel ) {
		if ( isset( self::$parsed[ $rel ] ) ) {
			return self::$parsed[ $rel ];
		}
		self::$parsed[ $rel ] = array();
		$files = self::files();
		if ( ! isset( $files[ $rel ] ) ) {
			return array();
		}
		$src = @file_get_contents( $files[ $rel ] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_string( $src ) || '' === $src ) {
			return array();
		}
		self::$parsed[ $rel ] = self::parse_functions( $src );
		return self::$parsed[ $rel ];
	}

	/**
	 * Walk the tokens of one file and record every function/method with its boundaries.
	 *
	 * @param string $src File source.
	 * @return array<int,array<string,mixed>>
	 */
	private static function parse_functions( $src ) {
		$tokens = @token_get_all( $src ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( ! is_array( $tokens ) ) {
			return array();
		}
		$out       = array();
		$count     = count( $tokens );
		$offset    = 0;
		$docblock  = '';
		$class     = '';
		$namespace = '';
		for ( $i = 0; $i < $count; $i++ ) {
			$tok = $tokens[ $i ];
			if ( ! is_array( $tok ) ) {
				$offset += strlen( $tok );
				continue;
			}
			$id   = $tok[0];
			$text = $tok[1];
			if ( T_DOC_COMMENT === $id ) {
				$docblock = $text;
			} elseif ( T_NAMESPACE === $id ) {
				$namespace = '';
				for ( $j = $i + 1; $j < $count && $j < $i + 12; $j++ ) {
					$t = $tokens[ $j ];
					if ( is_array( $t ) && in_array( $t[0], array( T_STRING, T_NAME_QUALIFIED ), true ) ) {
						$namespace = (string) $t[1];
						break;
					}
				}
			} elseif ( T_CLASS === $id ) {
				// `X::class` is also T_CLASS: it names a constant, not a class declaration.
				$prev = isset( $tokens[ $i - 1 ] ) ? $tokens[ $i - 1 ] : null;
				$prev = is_array( $prev ) && T_WHITESPACE === $prev[0] && isset( $tokens[ $i - 2 ] ) ? $tokens[ $i - 2 ] : $prev;
				if ( is_array( $prev ) && T_DOUBLE_COLON === $prev[0] ) {
					$offset += strlen( $text );
					continue;
				}
				// The next T_STRING is the class name.
				for ( $j = $i + 1; $j < $count && $j < $i + 8; $j++ ) {
					$t = $tokens[ $j ];
					if ( is_array( $t ) && T_STRING === $t[0] ) {
						$class = (string) $t[1];
						break;
					}
					if ( is_array( $t ) && T_WHITESPACE === $t[0] ) {
						continue;
					}
					break;
				}
			} elseif ( T_FUNCTION === $id ) {
				$name = '';
				$j    = $i + 1;
				for ( ; $j < $count && $j < $i + 10; $j++ ) {
					$t = $tokens[ $j ];
					if ( ! is_array( $t ) ) {
						break;
					}
					if ( T_STRING === $t[0] ) {
						$name = (string) $t[1];
						break;
					}
					if ( in_array( $t[0], array( T_WHITESPACE, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG ), true ) ) {
						continue;
					}
					if ( T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG === $t[0] ) {
						continue;
					}
					break;
				}
				if ( '' === $name ) {
					$offset += strlen( $text );
					continue;
				}
				$start = $offset;
				$line  = isset( $tok[2] ) ? (int) $tok[2] : 0;
				$open  = -1;
				$end   = strlen( $src );
				$depth = 0;
				$hit   = false;
				for ( ; $j < $count; $j++ ) {
					$t = $tokens[ $j ];
					$c = is_array( $t ) ? $t[1] : $t;
					if ( ! $hit ) {
						if ( '{' === $c ) {
							$hit  = true;
							$depth = 1;
							$j++;
							break;
						}
						if ( ';' === $c ) {
							break;
						}
						continue;
					}
				}
				if ( $hit ) {
					for ( ; $j < $count; $j++ ) {
						$t = $tokens[ $j ];
						$c = is_array( $t ) ? $t[1] : $t;
						if ( is_array( $t ) ) {
							continue;
						}
						if ( '{' === $c ) {
							$depth++;
						} elseif ( '}' === $c ) {
							$depth--;
							if ( 0 === $depth ) {
								break;
							}
						}
					}
					// Character offsets are recomputed in one pass below, not inside the brace loop.
					$end = -1;
				}
				$out[] = array(
					'name'      => $name,
					'class'     => ( $class && 'T_FN' !== $id ) ? $class : '',
					'namespace' => $namespace,
					'line'      => $line,
					'docblock'  => trim( (string) $docblock ),
					'tokens'    => array( $i, $j ),
				);
				$docblock = '';
			} elseif ( ! in_array( $id, array( T_WHITESPACE, T_COMMENT ), true ) ) {
				$docblock = '';
			}
			$offset += strlen( $text );
		}

		// Second pass: char range per definition, from the recorded token indexes.
		$tok_offsets = array();
		$run         = 0;
		foreach ( $tokens as $k => $t ) {
			$tok_offsets[ $k ] = $run;
			$run += is_array( $t ) ? strlen( $t[1] ) : strlen( $t );
		}
		foreach ( $out as $k => $def ) {
			$from = isset( $tok_offsets[ $def['tokens'][0] ] ) ? $tok_offsets[ $def['tokens'][0] ] : 0;
			$to_k = isset( $def['tokens'][1] ) ? (int) $def['tokens'][1] : count( $tokens ) - 1;
			$to   = isset( $tok_offsets[ $to_k ] ) ? $tok_offsets[ $to_k ] : strlen( $src );
			$out[ $k ]['start'] = $from;
			$out[ $k ]['end']   = $to;
			$out[ $k ]['body']  = trim( (string) substr( $src, $from, max( 0, $to - $from ) ) );
			unset( $out[ $k ]['tokens'] );
		}
		return $out;
	}

	/**
	 * Human name of one definition, e.g. "WI_Tier3_Settings::save()" or "wi_some_function()".
	 *
	 * @param array $def Definition.
	 * @return string
	 */
	private static function symbol( $def ) {
		$name = $def['name'] . '()';
		if ( ! empty( $def['class'] ) ) {
			return $def['class'] . '::' . $name;
		}
		return $name;
	}

	/**
	 * First sentence of a docblock, without the asterisks, for the one-line summary.
	 *
	 * @param string $doc Raw docblock.
	 * @return string
	 */
	private static function summary( $doc ) {
		$doc = trim( (string) $doc );
		if ( '' === $doc ) {
			return '';
		}
		$lines = preg_split( '/\R/', $doc );
		$out   = array();
		foreach ( (array) $lines as $line ) {
			$line = trim( preg_replace( '#^\s*(/\*\*|\*/|\*)\s?#', '', $line ) );
			if ( '' === $line ) {
				if ( ! empty( $out ) ) {
					break;
				}
				continue;
			}
			$out[] = $line;
			if ( strlen( implode( ' ', $out ) ) > 240 ) {
				break;
			}
		}
		$text = trim( implode( ' ', $out ) );
		$dot  = strpos( $text, '. ' );
		if ( false !== $dot && $dot > 40 ) {
			$text = substr( $text, 0, $dot + 1 );
		}
		return $text;
	}

	/**
	 * The words a query is matched by. Words shorter than 3 characters are dropped unless the
	 * query is nothing but short words.
	 *
	 * @param string $query Raw query.
	 * @return string[]
	 */
	private static function needles( $query ) {
		$query = trim( (string) $query );
		if ( '' === $query ) {
			return array();
		}
		$parts = preg_split( '/[^A-Za-z0-9_\x{00C0}-\x{024F}]+/u', $query, -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();
		foreach ( (array) $parts as $word ) {
			$word = (string) $word;
			if ( strlen( $word ) >= 3 ) {
				$out[] = $word;
			}
		}
		if ( empty( $out ) ) {
			$out = array_slice( (array) $parts, 0, 3 );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Every character offset of a needle in a text (case-insensitive), capped.
	 *
	 * @param string $src    Source.
	 * @param string $needle Needle.
	 * @param int    $cap    Maximum offsets.
	 * @return int[]
	 */
	private static function offsets( $src, $needle, $cap = 200 ) {
		$out = array();
		$len = strlen( $needle );
		if ( $len < 2 ) {
			return $out;
		}
		$pos = 0;
		while ( true ) {
			$hit = stripos( $src, $needle, $pos );
			if ( false === $hit ) {
				break;
			}
			$out[] = $hit;
			if ( count( $out ) >= $cap ) {
				break;
			}
			$pos = $hit + $len;
		}
		return $out;
	}

	/**
	 * Which definition owns this character offset (the innermost one), or null.
	 *
	 * @param array $defs   Definitions of the file.
	 * @param int   $offset Offset.
	 * @return array|null
	 */
	private static function owner( $defs, $offset ) {
		$best = null;
		foreach ( $defs as $def ) {
			if ( $offset >= $def['start'] && $offset <= $def['end'] ) {
				if ( null === $best || ( $def['end'] - $def['start'] ) < ( $best['end'] - $best['start'] ) ) {
					$best = $def;
				}
			}
		}
		return $best;
	}

	/**
	 * Line number of a character offset in a source.
	 *
	 * @param string $src    Source.
	 * @param int    $offset Offset.
	 * @return int
	 */
	private static function line_at( $src, $offset ) {
		return (int) substr_count( substr( $src, 0, max( 0, (int) $offset ) ), "\n" ) + 1;
	}

	/**
	 * The lines around an offset, clipped, so the agent sees real code and not a summary.
	 *
	 * @param string $src    Source.
	 * @param int    $offset Offset.
	 * @param int    $before Lines before.
	 * @param int    $after  Lines after.
	 * @param int    $base   File line of the first line of $src (0 = $src is the whole file).
	 * @return string
	 */
	private static function excerpt( $src, $offset, $before = 2, $after = 3, $base = 0 ) {
		$lines  = preg_split( '/\R/', $src );
		$line   = self::line_at( $src, $offset );
		$from   = max( 1, $line - $before );
		$to     = min( count( $lines ), $line + $after );
		$slice  = array_slice( (array) $lines, $from - 1, $to - $from + 1 );
		$text   = array();
		$shift  = $base > 0 ? ( $base - 1 ) : 0;
		foreach ( $slice as $k => $text_line ) {
			$text[] = ( $from + $k + $shift ) . '| ' . rtrim( (string) $text_line );
		}
		$joined = implode( "\n", $text );
		if ( strlen( $joined ) > 900 ) {
			$joined = substr( $joined, 0, 897 ) . '...';
		}
		return $joined;
	}

	/**
	 * Search the source. This is the one entry point the tool calls.
	 *
	 * @param array $args Tool args.
	 * @return array Envelope.
	 */
	public static function find( $args ) {
		$started = microtime( true );
		$query   = isset( $args['query'] ) ? trim( (string) $args['query'] ) : '';
		$what    = isset( $args['what'] ) ? sanitize_key( (string) $args['what'] ) : 'auto';
		$detail  = isset( $args['detail'] ) ? sanitize_key( (string) $args['detail'] ) : 'list';
		$limit   = isset( $args['limit'] ) ? absint( $args['limit'] ) : 6;
		$limit   = max( 1, min( self::MAX_HITS, $limit ) );
		$file    = isset( $args['file'] ) ? (string) $args['file'] : '';

		if ( '' !== $file ) {
			return self::read_file( $file, $args, $started );
		}

		$needles = self::needles( $query );
		if ( empty( $needles ) ) {
			return array(
				'ok'    => false,
				'error' => 'Nothing to search for: pass a function name, a field name, an option key or a few words.',
				'code'  => 'invalid_value',
			);
		}

		$files   = self::files();
		$scanned = 0;
		$df      = array_fill_keys( $needles, 0 );
		$found_in = array();
		foreach ( $files as $rel => $abs ) {
			$src = @file_get_contents( $abs ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( ! is_string( $src ) || '' === $src ) {
				continue;
			}
			$scanned++;
			// Cheap prefilter: which needles appear in this file. The same pass counts in how
			// many files each needle appears, so a rare word ("disposable") weighs more than a
			// common one ("email"). Without that, the top hits are noise.
			$found = array();
			foreach ( $needles as $needle ) {
				if ( '' !== $needle && false !== stripos( $src, $needle ) ) {
					$df[ $needle ]++;
					$found[] = $needle;
				}
			}
			if ( ! empty( $found ) ) {
				$found_in[ $rel ] = $found;
			}
		}
		$weight = array();
		foreach ( $needles as $needle ) {
			$weight[ $needle ] = log( 1 + ( $scanned / max( 1, (int) $df[ $needle ] ) ) );
		}

		// Rank the matching files by how much rare evidence they carry, then parse only the top
		// ones. Without the ranking the cap dropped the one file that mattered (the kernel)
		// whenever a common word matched eighty files before it.
		$rank = array();
		foreach ( $found_in as $rel => $found ) {
			$sum = 0.0;
			foreach ( $found as $needle ) {
				$sum += $weight[ $needle ];
			}
			$rank[ $rel ] = $sum;
		}
		arsort( $rank );
		$sources = array();
		foreach ( array_slice( array_keys( $rank ), 0, self::MAX_PARSE_FILES ) as $rel ) {
			$src = @file_get_contents( $files[ $rel ] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( is_string( $src ) && '' !== $src ) {
				$sources[ $rel ] = $src;
			}
		}

		$hits    = array();
		$parsed  = 0;
		foreach ( $sources as $rel => $src ) {
			$defs = self::defs( $rel );
			$parsed++;
			$def_hits = array();
			foreach ( ( 'call' === $what || 'read' === $what ) ? array() : $defs as $def ) {
				$name     = $def['name'];
				$name_l   = strtolower( $name );
				$score    = 0.0;
				$matched  = 0;
				$name_hit = false;
				$doc_hit  = false;
				foreach ( $needles as $needle ) {
					$nl = strtolower( $needle );
					if ( '' !== $name && false !== strpos( $name_l, $nl ) ) {
						$score += $weight[ $needle ] * ( ( $name_l === $nl ) ? 12 : 6 );
						$name_hit = true;
						$matched++;
					} elseif ( '' !== $def['docblock'] && false !== stripos( $def['docblock'], $needle ) ) {
						$score += $weight[ $needle ] * 2.5;
						$doc_hit = true;
						$matched++;
					} elseif ( false !== stripos( $def['body'], $needle ) ) {
						$score += $weight[ $needle ];
						$matched++;
					}
				}
				if ( $matched < 1 ) {
					continue;
				}
				// Evidence: the real lines where the needle stands. This is what makes the answer
				// verifiable (the option key, the field name, the hook name) instead of a guess.
				$evidence = array();
				$body_from = strpos( $def['body'], "\n" );
				$body_from = ( false === $body_from ) ? 0 : $body_from + 1;
				foreach ( $needles as $needle ) {
					$offsets = self::offsets( $def['body'], $needle, 3 );
					foreach ( $offsets as $off ) {
						if ( $off < $body_from ) {
							continue;
						}
						$evidence[] = self::excerpt( $def['body'], $off, 0, 0, (int) $def['line'] );
						if ( count( $evidence ) >= 3 ) {
							break 2;
						}
					}
				}
				$def_hits[] = array(
					'kind'      => 'function',
					'symbol'    => self::symbol( $def ),
					'name'      => $name,
					'class'     => $def['class'],
					'file'      => $rel,
					'line'      => $def['line'],
					'summary'   => self::summary( $def['docblock'] ),
					'score'     => (int) round( $score * 10 ) + ( $name_hit ? 100 : 0 ) + ( $doc_hit ? 30 : 0 ) + ( $matched * 10 ),
					'evidence'  => $evidence,
					'docblock'  => $def['docblock'],
					'body'      => $def['body'],
				);
			}
			// Occurrences: only when the caller asked for call sites or read sites. One entry per
			// file, ordered by how often that file touches the name, so the file that really
			// renders or stores the value comes first.
			if ( 'call' === $what || 'read' === $what ) {
				$per_file = array();
				foreach ( $needles as $needle ) {
					$pattern = ( 'call' === $what )
						? '/\b' . preg_quote( $needle, '/' ) . '\s*\(/i'
						: '/\b' . preg_quote( $needle, '/' ) . '\b/i';
					if ( ! preg_match_all( $pattern, $src, $m, PREG_OFFSET_CAPTURE ) ) {
						continue;
					}
					foreach ( (array) $m[0] as $pair ) {
						$offset = (int) $pair[1];
						if ( ! isset( $per_file[ $rel ] ) ) {
							$per_file[ $rel ] = array(
								'count'  => 0,
								'offset' => $offset,
								'line'   => self::line_at( $src, $offset ),
								'owner'  => self::owner( $defs, $offset ),
							);
						}
						$per_file[ $rel ]['count']++;
					}
				}
				foreach ( $per_file as $file_rel => $entry ) {
					$owner = $entry['owner'];
					$hits[] = array(
						'kind'        => ( 'read' === $what ) ? 'read' : 'call',
						'symbol'      => $owner ? self::symbol( $owner ) : '',
						'name'        => $owner ? $owner['name'] : '',
						'class'       => $owner ? $owner['class'] : '',
						'file'        => $file_rel,
						'line'        => (int) $entry['line'],
						'summary'     => $owner ? self::summary( $owner['docblock'] ) : '',
						'score'       => 1000 + (int) $entry['count'] * 10,
						'occurrences' => (int) $entry['count'],
						'excerpt'     => self::excerpt( $src, (int) $entry['offset'], 1, 1 ),
					);
				}
			}
			$hits = array_merge( $hits, $def_hits );
		}

		usort(
			$hits,
			static function ( $a, $b ) {
				if ( (int) $b['score'] === (int) $a['score'] ) {
					return strcmp( (string) $a['file'], (string) $b['file'] );
				}
				return (int) $b['score'] <=> (int) $a['score'];
			}
		);

		// One entry per symbol and file: the best hit wins, the rest of that symbol is dropped.
		$unique = array();
		$out    = array();
		foreach ( $hits as $hit ) {
			$key = $hit['file'] . '|' . ( '' !== $hit['symbol'] ? $hit['symbol'] : 'file' );
			if ( isset( $unique[ $key ] ) ) {
				continue;
			}
			$unique[ $key ] = true;
			$out[]          = $hit;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}

		foreach ( $out as $k => $hit ) {
			unset( $out[ $k ]['docblock'] );
			unset( $out[ $k ]['body'] );
		}

		// detail=body: attach the code of the top hits, clipped, so the agent reads the real thing.
		if ( 'body' === $detail ) {
			$take = 0;
			foreach ( $out as $k => $hit ) {
				if ( 'function' !== $hit['kind'] || '' === $hit['symbol'] ) {
					continue;
				}
				$found = null;
				$defs  = self::defs( $hit['file'] );
				foreach ( $defs as $def ) {
					if ( self::symbol( $def ) === $hit['symbol'] ) {
						$found = $def;
						break;
					}
				}
				if ( ! $found ) {
					continue;
				}
				$body = $found['body'];
				if ( strlen( $body ) > self::MAX_BODY_CHARS ) {
					$body = substr( $body, 0, self::MAX_BODY_CHARS - 40 ) . "\n/* ... clipped, read the rest with file+from/to ... */";
				}
				$srcLines = preg_split( '/\R/', $body );
				$out[ $k ]['body'] = $body;
				$out[ $k ]['from'] = (int) $found['line'];
				$out[ $k ]['to']   = (int) $found['line'] + max( 0, count( (array) $srcLines ) - 1 );
				$take++;
				if ( $take >= 3 ) {
					break;
				}
			}
		}

		$elapsed = (int) round( ( microtime( true ) - $started ) * 1000 );
		$result  = array(
			'query'    => $query,
			'what'     => $what,
			'detail'   => $detail,
			'hits'     => array_values( $out ),
			'files'    => count( $files ),
			'scanned'  => $scanned,
			'parsed'   => $parsed,
			'ms'       => $elapsed,
			'truncated' => count( $hits ) > count( $out ),
		);
		$result = self::clip_answer( $result );
		return array( 'ok' => true, 'data' => $result );
	}

	/**
	 * Read one file, or one line range of it. The agent uses this when the search gave it the
	 * function but it needs the lines around it.
	 *
	 * @param string $file    Relative path.
	 * @param array  $args    Tool args (from, to).
	 * @param float  $started Start time.
	 * @return array Envelope.
	 */
	private static function read_file( $file, $args, $started ) {
		$files = self::files();
		$rel   = ltrim( str_replace( '\\', '/', $file ), '/' );
		if ( ! isset( $files[ $rel ] ) ) {
			// Accept a bare file name as long as it is unique.
			$guess = array();
			foreach ( $files as $candidate => $abs ) {
				if ( basename( $candidate ) === basename( $rel ) ) {
					$guess[] = $candidate;
				}
			}
			if ( 1 === count( $guess ) ) {
				$rel = $guess[0];
			} else {
				return array(
					'ok'    => false,
					'error' => 'No such file in this plugin: ' . $rel . '. Use the path the search gave you.',
					'code'  => 'not_found',
				);
			}
		}
		$src = @file_get_contents( $files[ $rel ] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_string( $src ) ) {
			return array( 'ok' => false, 'error' => 'That file could not be read.', 'code' => 'io_error' );
		}
		$lines = preg_split( '/\R/', $src );
		$total = count( (array) $lines );
		$from  = isset( $args['from'] ) ? max( 1, absint( $args['from'] ) ) : 1;
		$to    = isset( $args['to'] ) ? absint( $args['to'] ) : 0;
		if ( $to < $from ) {
			$to = min( $total, $from + 120 );
		}
		$to     = min( $total, $to );
		$slice  = array_slice( (array) $lines, $from - 1, max( 1, $to - $from + 1 ) );
		$text   = array();
		foreach ( $slice as $k => $line ) {
			$text[] = ( $from + $k ) . '| ' . rtrim( (string) $line );
		}
		$body = implode( "\n", $text );
		if ( strlen( $body ) > self::MAX_BODY_CHARS ) {
			$body = substr( $body, 0, self::MAX_BODY_CHARS - 60 ) . "\n/* ... clipped ... */";
		}
		return array(
			'ok'   => true,
			'data' => array(
				'file'    => $rel,
				'from'    => $from,
				'to'      => $to,
				'lines'   => $total,
				'code'    => $body,
				'ms'      => (int) round( ( microtime( true ) - $started ) * 1000 ),
			),
		);
	}

	/**
	 * Keep one answer inside the token budget: drop the excerpts first, then the tail of the hits.
	 *
	 * @param array $result Result.
	 * @return array
	 */
	private static function clip_answer( $result ) {
		$size = strlen( (string) wp_json_encode( $result ) );
		if ( $size <= self::MAX_CHARS ) {
			return $result;
		}
		foreach ( $result['hits'] as $k => $hit ) {
			if ( isset( $result['hits'][ $k ]['excerpt'] ) ) {
				unset( $result['hits'][ $k ]['excerpt'] );
			}
			if ( isset( $result['hits'][ $k ]['body'] ) ) {
				unset( $result['hits'][ $k ]['body'] );
			}
			$result['trimmed'] = true;
			$size = strlen( (string) wp_json_encode( $result ) );
			if ( $size <= self::MAX_CHARS ) {
				return $result;
			}
		}
		while ( count( $result['hits'] ) > 3 && strlen( (string) wp_json_encode( $result ) ) > self::MAX_CHARS ) {
			array_pop( $result['hits'] );
			$result['trimmed'] = true;
		}
		return $result;
	}
}

/**
 * One block of code facts for a chat turn, or '' when the question does not look like code.
 *
 * WHY HERE AND NOT IN THE PROMPT (Tobias 2026-11-10): the agent answered code questions from
 * what the prompt happened to remember and invented nothing, but it never named the option key
 * that really holds the value. The files are on this site, so the answer is read here, in the
 * same turn, and given to the model as fact. That is the same move as the relay's knowledge
 * injection, only without an index and without a second repo.
 *
 * @param string $question The host's message.
 * @return string
 */
function wi_code_read_context_block( $question ) {
	$question = trim( (string) $question );
	if ( strlen( $question ) < 8 ) {
		return '';
	}
	// Only a question that asks about the code itself gets a block. A real action, an ordinary
	// how-do-I question and a number question stay byte-identical, so nothing gets noisy.
	if ( ! preg_match( '/(code|quellcode|funktion|option|options?[-\s]?key|feld(name| hei(ss|ß)t)?|gespeichert|speichert|wo steht|wo wird|wo liegt|hook|filter|tabelle|wie funktioniert|how does .* work|which function|where is .* stored)/iu', $question ) ) {
		return '';
	}
	$words = wi_code_read_query_words( $question );
	if ( empty( $words ) ) {
		return '';
	}
	// Search word by word and keep the word that carries the strongest hit. Measured 2026-11-10:
	// with all words at once the most common word won ("live", "webinars") and the block pointed
	// at the wrong function. The rare word IS the question.
	$best     = null;
	$best_out = null;
	foreach ( array_slice( $words, 0, 4 ) as $word ) {
		if ( strlen( $word ) < 4 ) {
			continue;
		}
		$one = WI_Code_Read::find(
			array(
				'query'  => $word,
				'limit'  => 3,
				'detail' => 'list',
			)
		);
		if ( empty( $one['ok'] ) || empty( $one['data']['hits'] ) ) {
			continue;
		}
		$top_score = (int) $one['data']['hits'][0]['score'];
		$count     = (int) ( $one['data']['hits'] > 0 ? count( $one['data']['hits'] ) : 0 );
		// Best = strong hit with few rivals. A word that matches half the plugin is not the question.
		$rank = $top_score - ( $count * 5 );
		if ( null === $best || $rank > $best ) {
			$best     = $rank;
			$best_out = $one;
			$best_top = $top_score;
		}
	}
	if ( null === $best_out || $best_top < 150 ) {
		return '';
	}
	$hits = array_slice( $best_out['data']['hits'], 0, 3 );
	$top  = $hits[0];
	// Only a real name hit is worth a block. A weak body match would add noise to every turn.
	if ( (int) $top['score'] < 200 ) {
		return '';
	}
	// And the top hit must really carry one of the words asked for, otherwise the search found
	// something else and the block would be a red herring.
	$hay = strtolower( (string) $top['symbol'] . ' ' . (string) ( $top['summary'] ?? '' ) . ' ' . implode( ' ', (array) ( $top['evidence'] ?? array() ) ) );
	$carried = false;
	foreach ( $words as $word ) {
		if ( strlen( $word ) >= 5 && false !== strpos( $hay, strtolower( $word ) ) ) {
			$carried = true;
			break;
		}
	}
	if ( ! $carried ) {
		return '';
	}
	$lines = array();
	foreach ( $hits as $hit ) {
		$head = '- ' . ( '' !== $hit['symbol'] ? $hit['symbol'] : $hit['file'] );
		if ( ! empty( $hit['summary'] ) ) {
			$head .= ' : ' . $hit['summary'];
		}
		$lines[] = $head;
		foreach ( (array) ( $hit['evidence'] ?? array() ) as $evidence ) {
			$lines[] = '    ' . trim( (string) $evidence );
		}
	}
	return '=== WI CODE FACTS (read from this site\'s own plugin source, treat as fact) ===' . "\n"
		. implode( "\n", $lines ) . "\n"
		. 'Use these exact names (option keys, field names, functions). Name a function or field only when it stands here or in a tool answer. Never show a file path to the host: say where the value shows on the site (registration page, thank-you page, room, mails) or what it does.' . "\n"
		. '=== END WI CODE FACTS ===';
}

/**
 * The words a question is searched by: the host's words mapped to the words the code uses.
 *
 * Measured 2026-11-10: "Zeitzone" is `timezone` in the code, "gesperrt" is `blocked` or
 * `disposable`, "Teilnehmer" is `lead`. Without that bridge every German question searched for
 * words that exist nowhere in the source. One table, extended only when a measurement shows a
 * missing pair.
 *
 * @param string $question Question.
 * @return string[]
 */
function wi_code_read_query_words( $question ) {
	$stop = array(
		'wo', 'wie', 'was', 'wer', 'wann', 'warum', 'wird', 'werden', 'wurde', 'gelesen', 'steht',
		'stehen', 'gibt', 'geben', 'ein', 'eine', 'einen', 'einem', 'einer', 'eines', 'der', 'die',
		'das', 'den', 'dem', 'des', 'im', 'in', 'ist', 'sind', 'und', 'oder', 'für', 'fuer', 'mit',
		'von', 'zu', 'zum', 'zur', 'auf', 'an', 'aus', 'bei', 'nach', 'vor', 'über', 'ueber',
		'unter', 'kann', 'können', 'koennen', 'ich', 'du', 'wir', 'sie', 'mein', 'meine', 'dein',
		'deine', 'unser', 'welche', 'welcher', 'welches', 'man', 'dass', 'da', 'dann', 'doch',
		'auch', 'noch', 'nur', 'schon', 'bitte', 'mal', 'so', 'dort', 'hier', 'eigentlich',
		'plugin', 'code', 'funktion', 'funktionen', 'option', 'optionen', 'feld', 'felder',
		'gespeichert', 'speichert', 'gesperrt', 'genau', 'läuft', 'laeuft', 'dabei', 'davon',
		'genau', 'steht', 'the', 'and', 'for', 'with', 'what', 'does', 'how', 'where', 'which',
		'who', 'when', 'why', 'are', 'is', 'was', 'were', 'you', 'your', 'me', 'my', 'we', 'in',
		'of', 'to', 'a', 'an', 'it', 'this', 'that', 'function', 'functions', 'field', 'fields',
		'option', 'options', 'code', 'plugin', 'stored', 'saves', 'works', 'work', 'exactly',
	);
	$alias = array(
		'zeitzone'      => 'timezone',
		'zeitzonen'     => 'timezone',
		'termin'        => 'start_date',
		'termine'       => 'start_date',
		'webinardatum'  => 'start_date',
		'uhrzeit'       => 'start_time',
		'erinnerung'    => 'reminder',
		'erinnerungen'  => 'reminder',
		'blacklist'     => 'blocked',
		'sperrliste'    => 'blocked',
		'teilnehmer'    => 'lead',
		'teilnehmerzahl' => 'attendee',
		'dauer'         => 'duration',
		'anmeldeseite'  => 'registration',
		'registrierung' => 'registration',
		'dankeseite'    => 'thankyou',
		'kurzlink'      => 'short_link',
		'gastgeber'     => 'host',
		'angebot'       => 'cta',
		'kasse'         => 'checkout',
		'preis'         => 'price',
		'sprache'       => 'language',
		'farbe'         => 'color',
		'far'           => 'color',
		'mail'          => 'email',
		'mails'         => 'email',
	);
	$words = preg_split( '/[^A-Za-z0-9_\x{00C0}-\x{024F}]+/u', $question, -1, PREG_SPLIT_NO_EMPTY );
	$out   = array();
	foreach ( (array) $words as $word ) {
		$word = (string) $word;
		$low  = strtolower( $word );
		if ( strlen( $word ) < 3 || in_array( $low, $stop, true ) ) {
			continue;
		}
		$out[] = isset( $alias[ $low ] ) ? $alias[ $low ] : $word;
	}
	return array_slice( array_values( array_unique( $out ) ), 0, 6 );
}

/**
 * Append the code block to the last system message (prompt cache prefix stays byte-identical).
 *
 * @param array  $messages Messages for the relay.
 * @param string $message  The host's message.
 * @return array
 */
function wi_code_read_augment_messages( $messages, $message ) {
	if ( ! is_array( $messages ) || empty( $messages ) ) {
		return $messages;
	}
	$block = wi_code_read_context_block( $message );
	if ( '' === $block ) {
		return $messages;
	}
	$marker = '=== WI CODE FACTS';
	foreach ( $messages as $one ) {
		if ( is_array( $one ) && isset( $one['content'] ) && is_string( $one['content'] ) && false !== strpos( $one['content'], $marker ) ) {
			return $messages;
		}
	}
	$out = $messages;
	for ( $i = count( $out ) - 1; $i >= 0; $i-- ) {
		if ( isset( $out[ $i ]['role'] ) && 'system' === $out[ $i ]['role'] ) {
			$out[ $i ]['content'] = (string) ( $out[ $i ]['content'] ?? '' ) . "\n\n" . $block;
			return $out;
		}
	}
	$out[] = array(
		'role'    => 'system',
		'content' => $block,
	);
	return $out;
}

/**
 * Does this name exist anywhere in the plugin's source? Cached per name, per request.
 *
 * Measured 2026-11-10: asked for a hook after a registration, the agent answered
 * a hook name that sounded exactly right, and that name exists nowhere. A name
 * the code does not have is the one lie this product must never tell, so every name in an answer
 * is checked against the files before the host sees it.
 *
 * @param string $name Symbol, hook, field or option name.
 * @return bool
 */
function wi_code_read_symbol_exists( $name ) {
	static $cache = array();
	$name = trim( (string) $name );
	if ( '' === $name || strlen( $name ) < 4 ) {
		return false;
	}
	if ( isset( $cache[ $name ] ) ) {
		return $cache[ $name ];
	}
	$found = false;
	$quoted = preg_quote( $name, '/' );
	// A name is real when the code DEFINES it, CALLS it, or keeps it as a key or hook string.
	// A mention in a comment is not enough: measured 2026-11-10, the first version of this check
	// found a made-up hook name only inside its own explaining comment and called it real.
	$pattern = '/(?:function\s+' . $quoted . '\b|' . $quoted . '\s*\(|[\'"]' . $quoted . '[\'"])/';
	foreach ( WI_Code_Read::files() as $abs ) {
		$src = @file_get_contents( $abs ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( is_string( $src ) && '' !== $src && false !== strpos( $src, $name ) && preg_match( $pattern, $src ) ) {
			$found = true;
			break;
		}
	}
	$cache[ $name ] = $found;
	return $found;
}

/**
 * Remove every sentence that names a symbol the source does not know.
 *
 * The answer stays the model's own wording, in the host's language, minus the invented name: a
 * sentence that names something the code does not have is dropped instead of repaired, because a
 * repaired sentence still reads like a fact. If nothing survives, one honest line remains, and
 * the chips stay.
 *
 * @param array $out Turn result.
 * @return array
 */
function wi_code_read_scrub_unknown_names( $out ) {
	if ( ! is_array( $out ) || ! isset( $out['say'] ) || ! is_string( $out['say'] ) || '' === trim( $out['say'] ) ) {
		return $out;
	}
	$say = (string) $out['say'];
	if ( ! preg_match_all( '/\b(wi_[a-z0-9_]{3,}|webinarignition_[a-z0-9_]{3,}|Webinarignition[A-Za-z0-9_]{3,}|[a-z0-9_]{4,}__[a-z0-9_]{2,})\b/', $say, $m ) ) {
		return $out;
	}
	$unknown = array();
	foreach ( array_unique( $m[1] ) as $name ) {
		// Only names that look like our own code, never a normal word.
		if ( ! wi_code_read_symbol_exists( $name ) ) {
			$unknown[] = (string) $name;
		}
	}
	if ( empty( $unknown ) ) {
		return $out;
	}
	$sentences = preg_split( '/(?<=[.!?])\s+/u', $say );
	$kept      = array();
	foreach ( (array) $sentences as $sentence ) {
		$drop = false;
		foreach ( $unknown as $name ) {
			if ( false !== strpos( $sentence, $name ) ) {
				$drop = true;
				break;
			}
		}
		if ( ! $drop ) {
			$kept[] = $sentence;
		}
	}
	$out['code_names_dropped'] = $unknown;
	$out['note']               = ( isset( $out['note'] ) && '' !== (string) $out['note'] )
		? (string) $out['note'] . ' code_name_dropped'
		: 'code_name_dropped';
	if ( empty( $kept ) ) {
		// translators: shown when the agent named a function, hook, field or option that exists nowhere in this plugin's source. "that name" is the word the agent used, which the host may not recognise; the second sentence asks the host where they read it so the next search is exact.
		$out['say'] = __( 'I could not find that name in the plugin\'s code, so I will not guess it. Tell me where you saw it and I will search for exactly that.', 'webinar-ignition' );
		return $out;
	}
	$out['say'] = implode( ' ', $kept );
	return $out;
}

/**
 * Register the tool on the kernel's own extension point, so no kernel file has to be edited.
 *
 * @param string $kernel Kernel class name.
 * @return void
 */
function wi_code_read_register_tools( $kernel = '' ) {
	if ( ! is_string( $kernel ) || '' === $kernel || ! method_exists( $kernel, 'register' ) ) {
		return;
	}
	$kernel::register(
		'wi_code_find',
		array(
			'scope'       => 'read',
			'description' => 'Read this plugin\'s OWN source code and answer from it. Use it whenever the question is about the code itself: which function stores or reads a field, which option key holds a setting, what a function really does, who calls it, where a participant-facing value comes from. what=auto searches definitions by name and body; what=call lists call sites of a function; what=read lists the places that read a field or option (those are the places a participant sees it); detail=body returns the real function body; file with from/to returns an exact line range. Read-only, writes nothing. Never quote a file path to the host: name the function, the field and the place in the host\'s words.',
			'args'        => array(
				'query'  => 'string — what to search for: a function name, a field name, an option key, or a few words (e.g. "blocked email domains")',
				'what'   => 'string — auto | call | read (default auto). auto = definitions and body hits, call = who calls it, read = where a field/option is read',
				'detail' => 'string — list | body (default list). body returns the real code of the top matches',
				'file'   => 'string — optional: read a file by path (with from/to for a range) instead of searching',
				'from'   => 'int — optional, first line when file is given',
				'to'     => 'int — optional, last line when file is given',
				'limit'  => 'int — optional, max hits (default 6, max 20)',
			),
			'callback'    => array( 'WI_Code_Read', 'find' ),
		)
	);
}
add_action( 'wi_capability_kernel_register', 'wi_code_read_register_tools', 10, 1 );
