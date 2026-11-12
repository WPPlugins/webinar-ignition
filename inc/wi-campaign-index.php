<?php
/**
 * Kompakter Index ueber alle Kampagnen: Name, Status, Sprache, Evergreen, letzter Speicherzeitpunkt.
 *
 * Die Webinar-Liste (UI/webinars-list.php) hat bisher bei jedem Seitenaufbau alle Kampagnen
 * geladen, nur um zu zaehlen, zu sortieren und die ersten Zeilen zu zeichnen: ein SELECT *,
 * danach ein Datenobjekt je Zeile (gemessen 10.11.2026 auf QA: 277 Kampagnen, 0,39 s nur fuer
 * die Einordnung, dazu der Speicher fuer alle Objekte gleichzeitig).
 *
 * Dieser Index haelt genau die Felder, die dafuer noetig sind, in einer Option und wird
 * hoechstens einmal je Stunde gebaut. Damit kommen Zaehler, Reihenfolge, Bucket und Suche
 * ohne Laden aus, und gezeichnet werden nur die Kampagnen der aktuellen Seite.
 *
 * Der Index ist eine abgeleitete Kopie. Er entscheidet nur ueber Reihenfolge, Bucket, Suche
 * und Zaehler. Charts, Rechte und Kampagnendaten kommen weiter aus den echten Daten, nie aus
 * diesem Array.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Optionsname des Index.
 *
 * @return string
 */
function wi_campaign_index_option() {
	return 'wi_campaign_index';
}

/**
 * Optionsname der Kopfdaten des Index (Bauzeitpunkt und Anzahl).
 *
 * @return string
 */
function wi_campaign_index_meta_option() {
	return 'wi_campaign_index_meta';
}

/**
 * Kampagnentabelle mit Prefix.
 *
 * @return string
 */
function wi_campaign_index_table() {
	global $wpdb;
	return $wpdb->prefix . 'webinarignition';
}

/**
 * Ein Kampagnen-Datenobjekt wieder freigeben.
 *
 * Gleiches Muster wie UI/webinars-list.php: der Manager haelt die Objekte in einem statischen
 * Array, dazu liegt je Kampagne eine Kopie im Objekt-Cache. Beides wird nach dem Lesen
 * geleert, damit der Speicher beim Bauen nicht mit der Zahl der Kampagnen waechst.
 *
 * @param int $campaign_id Kampagnen-ID.
 * @return void
 */
function wi_campaign_index_release( $campaign_id ) {
	$campaign_id = (int) $campaign_id;
	if ( $campaign_id < 1 ) {
		return;
	}
	if ( class_exists( 'WebinarignitionManager' ) ) {
		WebinarignitionManager::webinarignition_flush_webinar_data_cache( 'webinarignition_campaign_' . $campaign_id );
	}
	wp_cache_delete( 'webinarignition_campaign_' . $campaign_id, 'options' );
}

/**
 * Bucket einer Kampagne im Index: paused vor draft vor active.
 *
 * Die Reihenfolge ist dieselbe wie in der alten Liste: eine pausierte Kampagne zaehlt nicht
 * als Entwurf, auch wenn sie einen Entwurfsstatus traegt.
 *
 * @param array $entry Index-Eintrag.
 * @return string all|active|paused|draft
 */
function wi_campaign_index_bucket( $entry ) {
	if ( ! is_array( $entry ) ) {
		return 'active';
	}
	if ( ! empty( $entry['paused'] ) ) {
		return 'paused';
	}
	if ( isset( $entry['status'] ) && 'draft' === (string) $entry['status'] ) {
		return 'draft';
	}
	return 'active';
}

/**
 * Den Index aus den echten Daten neu bauen.
 *
 * Liest nur ID und appname aus der Tabelle, holt je Kampagne das Datenobjekt und gibt es
 * sofort wieder frei. Eine Zeile ohne Datenobjekt ist ein Rest eines abgebrochenen Anlegens
 * (Phantom) und kommt nicht in den Index, genau wie sie bisher nicht in der Liste stand.
 *
 * @return array Index, Schluessel ist die Kampagnen-ID.
 */
function wi_campaign_index_build() {
	global $wpdb;

	$entries = array();
	// Marke lesen, bevor die Tabelle gelesen wird: wi_campaign_index_mark_dirty() setzt sie,
	// wenn eine Kampagne gespeichert oder geloescht wird. Der Bau dauert rund eine Sekunde
	// fuer 277 Kampagnen, in dieser Zeit kann ein Speichervorgang den Index loeschen. Ohne
	// Marke schriebe dieser Bau danach seinen alten Stand zurueck, und der gaelte eine Stunde.
	$dirty_at = (string) get_option( 'wi_campaign_index_dirty_at', '' );

	$table   = wi_campaign_index_table();
	$rows    = $wpdb->get_results( "SELECT ID, appname FROM `{$table}` ORDER BY ID DESC", OBJECT ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	if ( ! is_array( $rows ) ) {
		$rows = array();
	}

	foreach ( $rows as $row ) {
		$campaign_id = isset( $row->ID ) ? (int) $row->ID : ( isset( $row->id ) ? (int) $row->id : 0 );
		if ( $campaign_id < 1 ) {
			continue;
		}

		$data = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id ) : null;
		if ( ! is_object( $data ) ) {
			unset( $data );
			wi_campaign_index_release( $campaign_id );
			continue;
		}

		$appname = isset( $row->appname ) ? (string) $row->appname : '';
		$name    = ( isset( $data->webinarURLName2 ) && '' !== trim( (string) $data->webinarURLName2 ) )
			? (string) $data->webinarURLName2
			: $appname;
		$lang    = ( isset( $data->webinar_lang ) && '' !== (string) $data->webinar_lang ) ? (string) $data->webinar_lang : 'en_US';

		$entries[ $campaign_id ] = array(
			'id'     => $campaign_id,
			'name'   => $name,
			'app'    => $appname,
			'status' => isset( $data->webinar_status ) ? (string) $data->webinar_status : '',
			'paused' => function_exists( 'wi_free_language_is_paused' ) && wi_free_language_is_paused( $data ),
			'lang'   => $lang,
			'auto'   => ( function_exists( 'webinarignition_is_auto' ) ) ? (bool) webinarignition_is_auto( $data ) : false,
			'saved'  => function_exists( 'wi_campaign_get_admin_saved_timestamp' ) ? (int) wi_campaign_get_admin_saved_timestamp( $campaign_id ) : 0,
		);

		unset( $data );
		wi_campaign_index_release( $campaign_id );
	}

	// Nichts speichern, wenn der Index leer waere, die Tabelle aber Zeilen hat: der Manager
	// kann auf einem Host mit 277 Webinaren nichts hergeben (kalter Cache, ein anderer
	// Fehler). Gespeichert waeren dann count 0 und db_count 277, die Frischepruefung faende
	// beide Zahlen stimmig, und der leere Index gaelte eine Stunde, obwohl alle Webinare da
	// sind. Ein vorhandener alter Index bleibt stehen und wird hier auch nicht geloescht.
	if ( count( $rows ) > 0 && empty( $entries ) ) {
		return $entries;
	}

	// Die Marke hat sich waehrend des Baus geaendert: ein Speichervorgang hat den Index
	// geloescht. Dann nichts schreiben, der Index bleibt geloescht, der naechste Aufruf baut neu.
	if ( (string) get_option( 'wi_campaign_index_dirty_at', '' ) !== $dirty_at ) {
		return $entries;
	}

	update_option( wi_campaign_index_option(), $entries, false );
	update_option(
		wi_campaign_index_meta_option(),
		array(
			'built' => time(),
			'count' => count( $entries ),
			// Zeilenstand der Tabelle, aus dem dieser Index gebaut wurde. Bewusst count( $rows )
			// und nicht count( $entries ): eine Zeile ohne Datenobjekt (Phantom) steht in der
			// Tabelle, aber nicht im Index. Und bewusst nicht COUNT(*) nach der Schleife: der Bau
			// dauert rund eine Sekunde, eine in dieser Zeit angelegte Kampagne waere im Index
			// nicht enthalten, in einem nachgezaehlten COUNT(*) aber schon, und der Index gaelte
			// dann faelschlich als aktuell.
			'db_count' => count( $rows ),
		),
		false
	);

	return $entries;
}

/**
 * Anzahl der Kampagnen in der Tabelle (einmal je Anfrage).
 *
 * @return int
 */
function wi_campaign_index_db_count() {
	static $count = null;
	if ( null !== $count ) {
		return $count;
	}
	global $wpdb;
	$table = wi_campaign_index_table();
	$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return $count;
}

/**
 * Den Index lesen und bei Bedarf neu bauen.
 *
 * Neu gebaut wird, wenn er fehlt, wenn der Bau zu alt ist (Filter wi_campaign_index_max_age,
 * Standard 3600 Sekunden) oder wenn der Zeilenstand der Tabelle nicht mehr der ist, aus dem der
 * Index gebaut wurde (Kampagne angelegt oder geloescht, ohne dass jemand den Index geleert hat).
 *
 * @param bool $force Auch bei frischem Index neu bauen.
 * @return array Index, Schluessel ist die Kampagnen-ID.
 */
function wi_campaign_index_get( $force = false ) {
	$index = get_option( wi_campaign_index_option(), null );
	$meta  = get_option( wi_campaign_index_meta_option(), array() );

	if ( $force ) {
		return wi_campaign_index_build();
	}
	if ( ! is_array( $index ) ) {
		return wi_campaign_index_build();
	}

	$built    = ( is_array( $meta ) && isset( $meta['built'] ) ) ? (int) $meta['built'] : 0;
	$max_age  = (int) apply_filters( 'wi_campaign_index_max_age', 3600 );
	$db_count = ( is_array( $meta ) && isset( $meta['db_count'] ) ) ? (int) $meta['db_count'] : -1;

	if ( $built < 1 || ( time() - $built ) > $max_age ) {
		return wi_campaign_index_build();
	}
	if ( ( is_array( $meta ) && isset( $meta['count'] ) ? (int) $meta['count'] : -1 ) !== count( $index ) ) {
		return wi_campaign_index_build();
	}
	// Verglichen wird der Zeilenstand der Tabelle beim Bau gegen den Zeilenstand jetzt, nicht
	// count( $index ) gegen den Zeilenstand: Zeilen ohne Datenobjekt (Phantom) stehen in der
	// Tabelle, aber nicht im Index, die beiden Zahlen sind also dauerhaft verschieden. Genau
	// daran hat sich der Index auf QA bei jedem Aufruf neu gebaut (gemessen 10.11.2026: 1,25 s
	// je Seitenaufbau, 277 Eintraege). Ein fehlendes db_count (Index aus 4.27.54) baut einmal
	// neu und traegt den Wert danach.
	if ( $db_count < 0 || wi_campaign_index_db_count() !== $db_count ) {
		return wi_campaign_index_build();
	}

	return $index;
}

/**
 * Den Index verwerfen, damit er beim naechsten Lesen neu gebaut wird.
 *
 * Wird nach jeder Aenderung gerufen, die eine Zeile der Liste verschiebt: Speichern einer
 * Kampagne (der Zeitstempel ist das Sortierfeld), Loeschen, Sprachwechsel.
 *
 * @return void
 */
function wi_campaign_index_mark_dirty() {
	// Marke vor dem Loeschen setzen: ein Bau, der schon laeuft (rund eine Sekunde fuer 277
	// Kampagnen), schreibt seinen alten Stand sonst nach dem Loeschen zurueck, und der gaelte
	// eine Stunde. wi_campaign_index_build() liest diese Marke vor seinem Durchlauf und
	// schreibt am Ende nur, wenn sie sich nicht geaendert hat. Die Marke bleibt stehen, sie
	// wird nur auf Gleichheit geprueft.
	update_option( 'wi_campaign_index_dirty_at', microtime( true ), false );
	delete_option( wi_campaign_index_option() );
	delete_option( wi_campaign_index_meta_option() );
}

/**
 * Minutenlauf: baut den Index nur, wenn er fehlt oder zu alt ist.
 *
 * Haengt am bestehenden 1-Minuten-Cron (webinarignition_cron_hook), damit ein spaeterer
 * Seitenaufbau den Index schon vorfindet und nicht selbst bauen muss.
 *
 * @return void
 */
function wi_campaign_index_cron() {
	$meta  = get_option( wi_campaign_index_meta_option(), array() );
	$built = ( is_array( $meta ) && isset( $meta['built'] ) ) ? (int) $meta['built'] : 0;
	$age   = ( $built > 0 ) ? ( time() - $built ) : PHP_INT_MAX;
	$max   = (int) apply_filters( 'wi_campaign_index_max_age', 3600 );

	if ( $age <= $max && is_array( get_option( wi_campaign_index_option(), null ) ) ) {
		return;
	}
	wi_campaign_index_build();
}
add_action( 'webinarignition_cron_hook', 'wi_campaign_index_cron', 30 );

/**
 * Eine Seite der Liste aus dem Index beantworten.
 *
 * Zaehler und Sprachzaehlung gelten fuer alle Kampagnen, nicht nur fuer die Treffer der Suche,
 * damit die Reiter ihre Gesamtzahlen behalten. Die Suche greift auf Name und appname, weil eine
 * umbenannte Kampagne sonst unter ihrem alten Namen nicht mehr zu finden waere.
 *
 * Sortiert wird nach dem letzten Speichern absteigend, bei Gleichstand nach ID absteigend. Das
 * ist dieselbe Regel, die die Liste bisher mit usort gebaut hat.
 *
 * @param array $args view (all|active|paused|draft), q (Suchtext), page (ab 1), per_page (1 bis 100).
 * @return array ids (array<int>), entries (id => Eintrag), total (int), page (int), counts (array), lang_counts (array)
 */
function wi_campaign_index_query( $args = array() ) {
	$args = wp_parse_args(
		(array) $args,
		array(
			'view'     => 'all',
			'q'        => '',
			'page'     => 1,
			'per_page' => 20,
		)
	);

	$view = sanitize_key( (string) $args['view'] );
	if ( ! in_array( $view, array( 'all', 'active', 'paused', 'draft' ), true ) ) {
		$view = 'all';
	}

	$q = trim( (string) $args['q'] );
	if ( function_exists( 'mb_substr' ) ) {
		$q = mb_substr( $q, 0, 100 );
	} else {
		$q = substr( $q, 0, 100 );
	}

	$page = (int) $args['page'];
	if ( $page < 1 ) {
		$page = 1;
	}
	$per_page = (int) $args['per_page'];
	if ( $per_page < 1 ) {
		$per_page = 20;
	}
	if ( $per_page > 100 ) {
		$per_page = 100;
	}

	$index = wi_campaign_index_get();

	$counts = array(
		'all'    => 0,
		'active' => 0,
		'paused' => 0,
		'draft'  => 0,
	);
	// Sprachzaehlung nur fuer pausierte Kampagnen: genau das zeigt die Sprachleiste an
	// ("English (2), Espanol (1)"). Sie kommt aus dem Index, damit sie kein Datenobjekt braucht.
	$lang_counts = array();

	foreach ( $index as $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}
		$bucket = wi_campaign_index_bucket( $entry );
		$counts['all']++;
		$counts[ $bucket ]++;
		if ( 'paused' === $bucket ) {
			$lang                 = isset( $entry['lang'] ) && '' !== (string) $entry['lang'] ? (string) $entry['lang'] : 'en_US';
			$lang_counts[ $lang ] = isset( $lang_counts[ $lang ] ) ? $lang_counts[ $lang ] + 1 : 1;
		}
	}

	$matches = array();
	foreach ( $index as $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}
		if ( 'all' !== $view && wi_campaign_index_bucket( $entry ) !== $view ) {
			continue;
		}
		if ( '' !== $q ) {
			$haystack_name = isset( $entry['name'] ) ? (string) $entry['name'] : '';
			$haystack_app  = isset( $entry['app'] ) ? (string) $entry['app'] : '';
			// mb_stripos, damit die Suche auch ausserhalb von ASCII die Gross- und
			// Kleinschreibung ignoriert ("ESPAÑOL" findet "Español"). stripos kennt nur
			// ASCII und laesst ein spanisches N mit Tilde oder ein deutsches Umlaut
			// ungefaltet, dort findet dann nur die exakte Schreibweise.
			$found_name = function_exists( 'mb_stripos' ) ? mb_stripos( $haystack_name, $q, 0, 'UTF-8' ) : stripos( $haystack_name, $q );
			$found_app  = function_exists( 'mb_stripos' ) ? mb_stripos( $haystack_app, $q, 0, 'UTF-8' ) : stripos( $haystack_app, $q );
			if ( false === $found_name && false === $found_app ) {
				continue;
			}
		}
		$matches[] = $entry;
	}

	usort(
		$matches,
		static function ( $a, $b ) {
			$as = isset( $a['saved'] ) ? (int) $a['saved'] : 0;
			$bs = isset( $b['saved'] ) ? (int) $b['saved'] : 0;
			if ( $as === $bs ) {
				$aid = isset( $a['id'] ) ? (int) $a['id'] : 0;
				$bid = isset( $b['id'] ) ? (int) $b['id'] : 0;
				return $bid <=> $aid;
			}
			return $bs <=> $as;
		}
	);

	$total = count( $matches );

	// Seite begrenzen: ein alter Link auf Seite 9 bei drei Seiten zeigt die letzte Seite mit
	// Zeilen statt einer leeren Liste.
	$pages = ( $total > 0 ) ? (int) ceil( $total / $per_page ) : 1;
	if ( $page > $pages ) {
		$page = $pages;
	}

	$slice   = array_slice( $matches, ( $page - 1 ) * $per_page, $per_page );
	$ids     = array();
	$entries = array();
	foreach ( $slice as $entry ) {
		$id = isset( $entry['id'] ) ? (int) $entry['id'] : 0;
		if ( $id < 1 ) {
			continue;
		}
		$ids[]           = $id;
		$entries[ $id ] = $entry;
	}

	return array(
		'ids'         => $ids,
		'entries'     => $entries,
		'total'       => $total,
		'page'        => $page,
		'counts'      => $counts,
		'lang_counts' => $lang_counts,
	);
}

/**
 * Die Tabellenzeilen zu einer Liste von IDs laden.
 *
 * Ein SELECT * fuer die sichtbaren Zeilen, nicht fuer alle. Die Reihenfolge kommt aus der
 * uebergebenen ID-Liste (also aus dem Index), nicht aus der Datenbank.
 *
 * @param int[] $ids Kampagnen-IDs.
 * @return array Map ID => Tabellenzeile.
 */
function wi_campaign_index_rows( $ids ) {
	global $wpdb;

	$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
	if ( empty( $ids ) ) {
		return array();
	}

	$table        = wi_campaign_index_table();
	$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE ID IN ({$placeholders})", $ids ), OBJECT );

	$out = array();
	foreach ( (array) $rows as $row ) {
		$row_id = isset( $row->ID ) ? (int) $row->ID : ( isset( $row->id ) ? (int) $row->id : 0 );
		if ( $row_id > 0 ) {
			$out[ $row_id ] = $row;
		}
	}

	return $out;
}
