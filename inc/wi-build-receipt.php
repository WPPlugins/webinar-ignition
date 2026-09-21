<?php
/**
 * WI Build Receipt — kein stiller Rückfall (P1b).
 *
 * Tobias 2026-08-29, Standard 1 + 2 des Themas "kein stiller Rückfall":
 *
 *   1. Jeder Rückfall läuft durch EINE Funktion, die ihn festhält — wi_degrade().
 *   2. Jeder Bau hinterlässt eine Quittung: Schritte, Sekunden, Modell, Token,
 *      abgeschnitten?, Quellen, Rückfälle.
 *
 * Der Anlass: im Generator (inc/wi-ai-genrator/wi-ai-generator.php) gab es
 * am 29.08.2026 dreiundsechzig Stellen, an denen etwas auf eine Grundvorlage
 * zurückfallen konnte. Ein Teil davon schrieb eine Zeile ins Logbuch, ein Teil
 * schwieg. Für den Gastgeber sah beides gleich aus: er bekam einen Text, der
 * nicht nach ihm klang, und erfuhr nie warum. Genau das hört hier auf.
 *
 * Die Datenschicht ist bewusst so gebaut, dass die Quittung SPÄTER ohne Umbau
 * auch dem Gastgeber gezeigt werden kann (offene Frage 3 im THEMA-Plan). Heute
 * wird sie nur geschrieben und gelesen; es gibt keine Oberfläche dafür.
 *
 * Was diese Datei NICHT tut, mit Absicht:
 *   - Sie verhindert keinen Rückfall. Sie hält ihn fest. Ob ein Rückfall
 *     überhaupt passieren darf, entscheidet weiterhin die aufrufende Stelle.
 *   - Sie wirft nie eine Ausnahme und bricht nie einen Bau ab. Eine kaputte
 *     Quittung darf niemals einen funktionierenden Bau kosten.
 *   - Sie speichert keine Kundendaten und keinen erzeugten Text — nur Namen,
 *     Gründe, Zahlen. Der Datenschutz-Wächter bleibt davon unberührt.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wie viele Quittungen aufgehoben werden. Rollend, älteste fliegt raus.
 *
 * Fünfzig ist bewusst klein: die Quittung ist ein Diagnosewerkzeug für die
 * letzten Tage, kein Archiv. Wer Langzeitzahlen will, nimmt das Lernbuch.
 */
if ( ! defined( 'WI_BUILD_RECEIPT_KEEP' ) ) {
	define( 'WI_BUILD_RECEIPT_KEEP', 50 );
}

/**
 * Option, in der die rollende Liste liegt.
 */
if ( ! defined( 'WI_BUILD_RECEIPT_OPTION' ) ) {
	define( 'WI_BUILD_RECEIPT_OPTION', 'wi_build_receipts' );
}

/**
 * Der Halter der laufenden Quittung.
 *
 * Ein Bau ist ein Anfrage-Vorgang; parallele Baue laufen in getrennten
 * PHP-Prozessen und stören sich deshalb nicht. Ein statischer Halter reicht,
 * ein Global wäre nur mehr Fläche für Fremdzugriff.
 *
 * @param array|null|false $set Interner Setzer. `false` heißt nur lesen.
 * @return array|null Die laufende Quittung oder null.
 */
function wi_build_receipt_holder( $set = false ) {
	static $current = null;

	if ( false !== $set ) {
		$current = $set;
	}

	return $current;
}

/**
 * Eine Quittung eröffnen. Ab hier wird alles mitgeschrieben.
 *
 * Doppelt eröffnen ist kein Fehler: die zweite Eröffnung gewinnt, die erste
 * wird als abgebrochen weggeschrieben. So geht auch bei einem Bau, der
 * unterwegs abstürzt, die bisherige Spur nicht verloren.
 *
 * @param array $context Freie Angaben zum Bau: webinar_id, scope, actor, typ.
 * @return string Die Bau-Kennung.
 */
function wi_build_receipt_open( $context = array() ) {
	$running = wi_build_receipt_holder();
	if ( is_array( $running ) ) {
		wi_build_receipt_close( 'abandoned' );
	}

	$build_id = 'b' . gmdate( 'YmdHis' ) . '-' . substr( md5( uniqid( '', true ) ), 0, 6 );

	wi_build_receipt_holder(
		array(
			'build_id'    => $build_id,
			'opened_gmt'  => gmdate( 'Y-m-d H:i:s' ),
			'started_at'  => microtime( true ),
			'context'     => is_array( $context ) ? $context : array(),
			'steps'       => array(),
			'degradings'  => array(),
			'sources'     => array(),
			'models'      => array(),
			'tokens_in'   => 0,
			'tokens_out'  => 0,
			'truncated'   => 0,
			'status'      => 'running',
		)
	);

	return $build_id;
}

/**
 * Läuft gerade ein Bau?
 *
 * @return bool
 */
function wi_build_receipt_is_open() {
	return is_array( wi_build_receipt_holder() );
}

/**
 * Die laufende Quittung ansehen, ohne sie zu verändern.
 *
 * @return array|null
 */
function wi_build_receipt_current() {
	$receipt = wi_build_receipt_holder();

	return is_array( $receipt ) ? $receipt : null;
}

/**
 * Einen Schritt festhalten: was wurde gemacht, wie lange, mit welchem Modell.
 *
 * @param string $name Name des Schritts, z. B. 'webinar_content' oder 'landing_page'.
 * @param array  $data Freie Zahlen: seconds, model, tokens_in, tokens_out, finish_reason, fields.
 * @return void
 */
function wi_build_receipt_step( $name, $data = array() ) {
	$receipt = wi_build_receipt_holder();
	if ( ! is_array( $receipt ) ) {
		return;
	}

	$data = is_array( $data ) ? $data : array();

	$step = array(
		'name' => (string) $name,
		'gmt'  => gmdate( 'H:i:s' ),
	);

	foreach ( array( 'seconds', 'model', 'tokens_in', 'tokens_out', 'finish_reason', 'fields', 'note' ) as $key ) {
		if ( isset( $data[ $key ] ) ) {
			$step[ $key ] = $data[ $key ];
		}
	}

	$receipt['steps'][] = $step;

	// Summen mitziehen, damit die Quittung ohne Nachrechnen lesbar ist.
	if ( isset( $data['tokens_in'] ) ) {
		$receipt['tokens_in'] += (int) $data['tokens_in'];
	}
	if ( isset( $data['tokens_out'] ) ) {
		$receipt['tokens_out'] += (int) $data['tokens_out'];
	}
	if ( ! empty( $data['model'] ) && ! in_array( (string) $data['model'], $receipt['models'], true ) ) {
		$receipt['models'][] = (string) $data['model'];
	}
	// "length" ist die Antwort des Anbieters für: ich wurde abgeschnitten.
	if ( isset( $data['finish_reason'] ) && 'length' === (string) $data['finish_reason'] ) {
		$receipt['truncated']++;
	}

	wi_build_receipt_holder( $receipt );
}

/**
 * Festhalten, welche Quellen in den Bau geflossen sind.
 *
 * Nur Herkunft und Umfang, nie der Inhalt — die Quittung soll auch dann
 * unbedenklich sein, wenn sie später jemand ansieht.
 *
 * @param string $kind  Art der Quelle: 'named', 'harvested', 'upload', 'research', 'chat'.
 * @param string $label Kurze Bezeichnung, z. B. eine Adresse oder ein Dateiname.
 * @param int    $chars Wie viele Zeichen davon im Prompt gelandet sind.
 * @return void
 */
function wi_build_receipt_source( $kind, $label = '', $chars = 0 ) {
	$receipt = wi_build_receipt_holder();
	if ( ! is_array( $receipt ) ) {
		return;
	}

	$receipt['sources'][] = array(
		'kind'  => (string) $kind,
		'label' => (string) $label,
		'chars' => (int) $chars,
	);

	wi_build_receipt_holder( $receipt );
}

/**
 * DIE EINE RÜCKFALL-TÜR.
 *
 * Jeder Rückfall im Bau geht hier durch — ohne Ausnahme. Wer irgendwo eine
 * Grundvorlage einsetzt, weil die KI nichts oder Unbrauchbares geliefert hat,
 * ruft vorher diese Funktion. Damit gilt: was nicht durch wi_degrade() ging,
 * ist ein Fehler im Code, nicht ein stiller Rückfall im Produkt.
 *
 * Absichtlich ohne Rückgabewert und ohne Nebenwirkung auf den Bau: die
 * aufrufende Stelle entscheidet weiterhin selbst, was sie stattdessen einsetzt.
 * Diese Funktion urteilt nicht, sie erinnert sich.
 *
 * @param string $where  Wo es passierte, maschinenlesbar: 'landing_page', 'host_harvest_select'.
 * @param string $why    Warum, maschinenlesbar: 'empty_response', 'parse_fail', 'truncated', 'no_license'.
 * @param array  $detail Freie Zusatzangaben (kurz halten, keine Kundentexte).
 * @return void
 */
function wi_degrade( $where, $why, $detail = array() ) {
	$where  = (string) $where;
	$why    = (string) $why;
	$detail = is_array( $detail ) ? $detail : array();

	$entry = array(
		'where'  => $where,
		'why'    => $why,
		'gmt'    => gmdate( 'Y-m-d H:i:s' ),
		'detail' => $detail,
	);

	$receipt = wi_build_receipt_holder();
	if ( is_array( $receipt ) ) {
		$receipt['degradings'][] = $entry;
		wi_build_receipt_holder( $receipt );
	} else {
		// Kein Bau offen — trotzdem festhalten. Ein Rückfall ohne Quittung ist
		// genau der Fall, den wir abschaffen wollen; er darf nicht verschwinden,
		// nur weil jemand vergessen hat, die Quittung zu eröffnen.
		wi_build_receipt_orphan( $entry );
	}

	/**
	 * Damit andere Teile (Gespräch, Lernbuch, Trichter) sofort mitbekommen,
	 * dass etwas zurückgefallen ist — ohne dass diese Datei sie kennen muss.
	 *
	 * @param string $where  Wo.
	 * @param string $why    Warum.
	 * @param array  $detail Zusatzangaben.
	 */
	do_action( 'wi_build_degraded', $where, $why, $detail );
}

/**
 * Rückfälle aufheben, die außerhalb eines Baus passiert sind.
 *
 * Rollend und klein. Wenn hier viel landet, fehlt irgendwo ein
 * wi_build_receipt_open() — das ist dann der eigentliche Befund.
 *
 * @param array $entry Der Eintrag aus wi_degrade().
 * @return void
 */
function wi_build_receipt_orphan( $entry ) {
	$orphans = get_option( 'wi_build_degrade_orphans', array() );
	if ( ! is_array( $orphans ) ) {
		$orphans = array();
	}

	$orphans[] = $entry;
	if ( count( $orphans ) > 30 ) {
		$orphans = array_slice( $orphans, -30 );
	}

	update_option( 'wi_build_degrade_orphans', $orphans, false );
}

/**
 * Die Quittung abschließen und wegschreiben.
 *
 * @param string $status 'done', 'failed' oder 'abandoned'.
 * @return array|null Die abgeschlossene Quittung.
 */
function wi_build_receipt_close( $status = 'done' ) {
	$receipt = wi_build_receipt_holder();
	if ( ! is_array( $receipt ) ) {
		return null;
	}

	$receipt['status']      = (string) $status;
	$receipt['closed_gmt']  = gmdate( 'Y-m-d H:i:s' );
	$receipt['seconds']     = round( microtime( true ) - (float) $receipt['started_at'], 1 );
	$receipt['degradings_n'] = count( $receipt['degradings'] );
	$receipt['steps_n']      = count( $receipt['steps'] );
	unset( $receipt['started_at'] );

	$all = get_option( WI_BUILD_RECEIPT_OPTION, array() );
	if ( ! is_array( $all ) ) {
		$all = array();
	}

	$all[] = $receipt;
	if ( count( $all ) > WI_BUILD_RECEIPT_KEEP ) {
		$all = array_slice( $all, -WI_BUILD_RECEIPT_KEEP );
	}

	update_option( WI_BUILD_RECEIPT_OPTION, $all, false );
	wi_build_receipt_holder( null );

	/**
	 * Für Trichter und Lernbuch: ein Bau ist fertig, hier ist die ganze Quittung.
	 *
	 * @param array $receipt Die abgeschlossene Quittung.
	 */
	do_action( 'wi_build_receipt_closed', $receipt );

	return $receipt;
}

/**
 * Herkunft je Feld festhalten (P7).
 *
 * Beantwortet die Frage, die der Gastgeber wirklich hat: *welche* seiner Texte
 * sind eigentlich Standardtexte? Ein Bau, der zur Hälfte aus Grundvorlage
 * besteht, sieht fertig aus und klingt nicht nach ihm — und heute erfährt er
 * das nirgends.
 *
 * Ermittelt durch Vergleich statt durch Buchführung: die Grundvorlage geht in
 * die Zusammenführung hinein, die fertige Kampagne kommt heraus, und was sich
 * dabei geändert hat, hat die KI geschrieben. Das bleibt richtig, auch wenn
 * später jemand ein Feld ergänzt und diese Datei nie sieht.
 *
 * Nur Textfelder werden gezählt. Schalter, Zahlen, Farben, IDs und interne
 * Felder sagen nichts darüber, ob etwas nach dem Gastgeber klingt.
 *
 * @param array $before      Grundvorlage vor der Zusammenführung.
 * @param array $after       Fertige Kampagne danach.
 * @param bool  $had_sources Lag Material des Gastgebers im Auftrag?
 * @return array{written:int,source:int,template:int,fields:array<string,string>}
 */
function wi_build_receipt_field_origins( $before, $after, $had_sources = false ) {
	$origins = array(
		'written'  => 0,
		'source'   => 0,
		'template' => 0,
		'fields'   => array(),
	);

	if ( ! is_array( $before ) || ! is_array( $after ) ) {
		return $origins;
	}

	$written_kind = $had_sources ? 'source' : 'written';

	foreach ( $after as $key => $value ) {
		if ( ! is_string( $value ) ) {
			continue;
		}

		// Nur was ein Mensch liest. Alles andere verzerrt die Zahl, die der
		// Gastgeber als "3 von 12 sind Standard" zu sehen bekommt.
		if ( ! preg_match( '/(desc|headline|body|sbj|subject|title|text|cta|button|label|heading|preview|message)/i', (string) $key ) ) {
			continue;
		}
		// Interne und technische Felder raus.
		if ( preg_match( '/^(wi_reference|lp_cta_video|template_[0-9]|images?$)/i', (string) $key ) ) {
			continue;
		}
		if ( '' === trim( $value ) ) {
			continue;
		}

		$was  = isset( $before[ $key ] ) && is_string( $before[ $key ] ) ? $before[ $key ] : '';
		$kind = ( $was === $value ) ? 'template' : $written_kind;

		$origins[ $kind ]++;
		$origins['fields'][ (string) $key ] = $kind;
	}

	$receipt = wi_build_receipt_holder();
	if ( is_array( $receipt ) ) {
		$receipt['origins'] = $origins;
		wi_build_receipt_holder( $receipt );
	}

	return $origins;
}

/**
 * Der Satz zur Herkunft, den der Gastgeber lesen kann (P7).
 *
 * Bewusst als Frage, nicht als Meldung: er soll entscheiden, nicht erschrecken.
 * Ist nichts Standard geblieben, sagt es das genauso deutlich — eine gute
 * Nachricht ist auch eine Nachricht.
 *
 * @param array $receipt Eine Quittung mit `origins`.
 * @return string Leerer String, wenn nichts zu sagen ist.
 */
function wi_build_receipt_origin_question( $receipt ) {
	if ( ! is_array( $receipt ) || empty( $receipt['origins'] ) || ! is_array( $receipt['origins'] ) ) {
		return '';
	}

	$o     = $receipt['origins'];
	$std   = isset( $o['template'] ) ? (int) $o['template'] : 0;
	$total = $std
		+ ( isset( $o['written'] ) ? (int) $o['written'] : 0 )
		+ ( isset( $o['source'] ) ? (int) $o['source'] : 0 );

	if ( $total < 1 ) {
		return '';
	}

	if ( 0 === $std ) {
		return _x( 'Every text on your pages and emails was written for you — nothing is left on a standard wording.', 'admin_marketing', 'webinar-ignition' );
	}

	return sprintf(
		/* translators: 1: how many texts are still the standard wording, 2: how many texts there are in total. */
		_x( '%1$d of %2$d texts are still our standard wording rather than yours. Want me to rewrite those in your voice?', 'admin_marketing', 'webinar-ignition' ),
		$std,
		$total
	);
}

/**
 * Den Spiegel in die Quittung legen (P8).
 *
 * Getrennt von wi_degrade(): ein Rückfall ist ein Ereignis, der Spiegel ist ein
 * Satz für einen Menschen. Beides landet in derselben Quittung, aber die
 * Oberfläche soll den Satz zeigen können, ohne Ereignisse durchsuchen zu müssen.
 *
 * @param string $sentence Der Satz für den Gastgeber.
 * @param array  $verdict  Das Urteil aus wi_build_material_thin().
 * @return void
 */
function wi_build_receipt_note_mirror( $sentence, $verdict = array() ) {
	$receipt = wi_build_receipt_holder();
	if ( ! is_array( $receipt ) ) {
		return;
	}

	$receipt['mirror'] = array(
		'sentence' => (string) $sentence,
		'verdict'  => is_array( $verdict ) ? $verdict : array(),
	);

	wi_build_receipt_holder( $receipt );
}

/**
 * Ist das Material dünn? (P8 — kein Bau ins Blaue.)
 *
 * Gemessen am 29.08. im Vergleichslauf (P5): mit gar keinem Material bricht der
 * Bau ab (`terminated` nach 60,8 s). Mit der genannten Quelle an Rang 1 entstand
 * als einzige Variante eine echte Überschrift statt des zurückgegebenen Titels.
 * Dünnes Material ist also kein Schönheitsfehler — es ist der Unterschied
 * zwischen „klingt nach mir" und „habe ich so eingetippt".
 *
 * FESTE REGEL, damit niemand raten muss (offene Frage 2 im THEMA-Plan):
 * dünn ist es, wenn **keine Quelle** vorliegt UND der Gastgeber selbst **wenig**
 * geschrieben hat. Beides zusammen — eines allein reicht nicht:
 *   - wer eine Quelle hat, hat genug, auch wenn er kurz angebunden ist;
 *   - wer ausführlich erzählt, hat genug, auch ohne Webseite.
 *
 * Die Funktion urteilt und baut nicht. Was mit dem Urteil geschieht,
 * entscheidet die aufrufende Stelle.
 *
 * @param array  $wizard_session    Sitzung: webinar_title, target_audience, primary_goal, intent.
 * @param string $harvested_context Material aus Quellen, Dateien, Recherche.
 * @return array{thin:bool,reason:string,own_chars:int,source_chars:int}
 */
function wi_build_material_thin( $wizard_session, $harvested_context = '' ) {
	$source_chars = strlen( trim( (string) $harvested_context ) );

	// NUR VERSCHIEDENES ZAEHLEN. build_wizard_session_for_agent() fuellt leere Felder mit
	// dem Titel auf ('' === $audience ? $topic : $title) — wer nur einen Titel eingetippt
	// hat, haette bei blossem Zusammenzaehlen dreimal denselben Satz und saehe reichlich
	// versorgt aus. Doppeltes ist kein zusaetzliches Wissen.
	$seen = array();
	foreach ( array( 'webinar_title', 'target_audience', 'primary_goal', 'intent', 'topic' ) as $key ) {
		if ( empty( $wizard_session[ $key ] ) || ! is_string( $wizard_session[ $key ] ) ) {
			continue;
		}
		$value = trim( $wizard_session[ $key ] );
		$mark  = strtolower( preg_replace( '/\s+/', ' ', $value ) );
		if ( '' === $mark || isset( $seen[ $mark ] ) ) {
			continue;
		}
		$seen[ $mark ] = $value;
	}
	$own_chars = strlen( trim( implode( ' ', $seen ) ) );

	/**
	 * Ab wann eine Quelle als vorhanden gilt. 400 Zeichen sind etwa ein Absatz —
	 * darunter ist es eine Überschrift und ein Cookie-Hinweis, kein Material.
	 *
	 * @param int $chars Schwelle.
	 */
	$source_floor = (int) apply_filters( 'wi_build_material_source_floor', 400 );

	/**
	 * Ab wann der Gastgeber selbst genug erzählt hat.
	 *
	 * 140 Zeichen an UNTERSCHIEDLICHEM Inhalt (Dopplungen zählen nicht mit, siehe
	 * oben). Gemessen an einem echten Fall: Titel „Webinare verkaufen" + Zielgruppe
	 * „Coaches und Berater, die schon Webinare halten aber kaum etwas verkaufen" +
	 * Ziel „Am Ende buchen zehn Prozent ein Erstgespräch, ohne Druck" = 149 Zeichen.
	 * Das ist Zielgruppe UND Versprechen UND Ziel — daraus lässt sich schreiben.
	 * Ein blosser Titel (18 Zeichen) bleibt darunter, und das ist richtig so.
	 *
	 * @param int $chars Schwelle.
	 */
	$own_floor = (int) apply_filters( 'wi_build_material_own_floor', 140 );

	$has_source = ( $source_chars >= $source_floor );
	$has_own    = ( $own_chars >= $own_floor );

	$thin = ( ! $has_source && ! $has_own );

	$reason = 'ok';
	if ( $thin ) {
		$reason = ( 0 === $source_chars && 0 === $own_chars ) ? 'nothing_at_all' : 'too_little_of_both';
	}

	return array(
		'thin'         => $thin,
		'reason'       => $reason,
		'own_chars'    => $own_chars,
		'source_chars' => $source_chars,
	);
}

/**
 * Der Spiegel: was jetzt herauskäme, in einem Satz für den Gastgeber (P8).
 *
 * Nicht „zu wenig Material" — das ist ein Vorwurf und sagt ihm nichts. Sondern:
 * *das* bekommst du gerade, und *so* wird es besser. Er entscheidet, ob ihm das
 * reicht; wir bauen nicht heimlich etwas Dünnes und tun so, als wäre es fertig.
 *
 * @param array $verdict Rückgabe von wi_build_material_thin().
 * @return string Leerer String, wenn das Material reicht.
 */
function wi_build_material_mirror( $verdict ) {
	if ( ! is_array( $verdict ) || empty( $verdict['thin'] ) ) {
		return '';
	}

	if ( 'nothing_at_all' === $verdict['reason'] ) {
		return _x(
			'Right now I have almost nothing to work from, so what I would build would be our standard wording with your title on top — it would not sound like you. Give me one of these and it changes completely: your website address, a PDF or one-pager, or just tell me in two or three sentences who this is for and what they can do afterwards. You can speak it instead of typing.',
			'admin_marketing',
			'webinar-ignition'
		);
	}

	return _x(
		'I have a little from you, but not enough for pages that sound like you — a good part would end up as our standard wording. The fastest fix: your website address, a PDF, or two or three spoken sentences about who this is for and what they can do afterwards. Then I will write it in your voice instead of ours.',
		'admin_marketing',
		'webinar-ignition'
	);
}

/**
 * Sicherheitsnetz: bricht ein Bau mittendrin ab — Zeitüberschreitung, schwerer
 * Fehler, Abbruch durch den Browser —, dann wird die bis dahin gesammelte Spur
 * trotzdem weggeschrieben, statt mit dem Prozess zu verschwinden.
 *
 * Genau dieser Fall ist der interessanteste: ein Bau, der sauber durchläuft,
 * erzählt wenig; einer, der abbricht, erzählt alles. Priorität 1, damit wir
 * vor anderen shutdown-Anhängseln dran sind.
 *
 * @return void
 */
function wi_build_receipt_close_on_shutdown() {
	if ( ! wi_build_receipt_is_open() ) {
		return;
	}

	wi_build_receipt_close( 'interrupted' );
}
add_action( 'shutdown', 'wi_build_receipt_close_on_shutdown', 1 );

/**
 * Die letzten Quittungen lesen, jüngste zuerst.
 *
 * @param int $limit Wie viele.
 * @return array
 */
function wi_build_receipts_recent( $limit = 20 ) {
	$all = get_option( WI_BUILD_RECEIPT_OPTION, array() );
	if ( ! is_array( $all ) || empty( $all ) ) {
		return array();
	}

	$all = array_reverse( $all );

	return array_slice( $all, 0, max( 1, (int) $limit ) );
}

/**
 * Eine Quittung an ihrer Kennung finden.
 *
 * @param string $build_id Die Bau-Kennung.
 * @return array|null
 */
function wi_build_receipt_get( $build_id ) {
	$build_id = (string) $build_id;
	if ( '' === $build_id ) {
		return null;
	}

	$all = get_option( WI_BUILD_RECEIPT_OPTION, array() );
	if ( ! is_array( $all ) ) {
		return null;
	}

	foreach ( array_reverse( $all ) as $receipt ) {
		if ( isset( $receipt['build_id'] ) && (string) $receipt['build_id'] === $build_id ) {
			return $receipt;
		}
	}

	return null;
}

/**
 * Eine Quittung in einen Satz fassen, den ein Mensch lesen kann.
 *
 * Bewusst hier und nicht in der Oberfläche: sobald die Quittung dem Gastgeber
 * gezeigt werden soll, gibt es den Satz schon und niemand erfindet ihn neu.
 * Englisch als Quelltext, Übersetzung über Loco wie überall sonst.
 *
 * @param array $receipt Eine abgeschlossene Quittung.
 * @return string
 */
function wi_build_receipt_summary( $receipt ) {
	if ( ! is_array( $receipt ) || empty( $receipt['build_id'] ) ) {
		return '';
	}

	$steps     = isset( $receipt['steps_n'] ) ? (int) $receipt['steps_n'] : 0;
	$seconds   = isset( $receipt['seconds'] ) ? (float) $receipt['seconds'] : 0;
	$degraded  = isset( $receipt['degradings_n'] ) ? (int) $receipt['degradings_n'] : 0;
	$truncated = isset( $receipt['truncated'] ) ? (int) $receipt['truncated'] : 0;

	$summary = sprintf(
		/* translators: 1: number of build steps, 2: seconds the build took. */
		_x( '%1$d steps in %2$s seconds.', 'admin_ui', 'webinar-ignition' ),
		$steps,
		number_format_i18n( $seconds, 1 )
	);

	if ( $degraded > 0 ) {
		$summary .= ' ' . sprintf(
			/* translators: %d: how many parts fell back to a standard text. */
			_x( '%d part(s) fell back to a standard text.', 'admin_ui', 'webinar-ignition' ),
			$degraded
		);
	}

	if ( $truncated > 0 ) {
		$summary .= ' ' . sprintf(
			/* translators: %d: how many answers were cut off mid-sentence. */
			_x( '%d answer(s) were cut off and written again.', 'admin_ui', 'webinar-ignition' ),
			$truncated
		);
	}

	if ( 0 === $degraded && 0 === $truncated ) {
		$summary .= ' ' . _x( 'Everything was written for you.', 'admin_ui', 'webinar-ignition' );
	}

	return $summary;
}
