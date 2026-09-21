<?php
/**
 * Anrede — du oder Sie, und zwar überall gleich.
 *
 * Gemessen am 29.08.2026 (Vergleichslauf P5): im gesamten Auftrag für die
 * Anmeldeseite stand **kein einziges Wort** zur Anrede. Das Modell entschied
 * pro Lauf neu — derselbe Auftrag ergab einmal „du" und zweimal „Sie". Eine
 * Kampagne, deren Anmeldeseite siezt und deren Mails duzen, wirkt für den
 * Teilnehmer wie zwei verschiedene Absender.
 *
 * Tobias 2026-08-29, Entscheidung: **beides, je nach Quelle.** Die Sprache gibt
 * den Ausgangspunkt, aber das eigene Material des Gastgebers schlägt ihn — denn
 * es IST seine Stimme. Und sein Text kann selbst gemischt sein; dann darf keine
 * der beiden Seiten so tun, als sei die Sache klar.
 *
 * Die Rangfolge (Tobias 2026-08-29):
 *
 *   1. **Was der Gastgeber mitbringt** — seine Quellen, seine Dateien, sein
 *      Gespräch. Schreibt er durchgehend „du", schreiben wir „du". Wer seine
 *      Leute duzt, duzt sie.
 *   2. **Die WordPress-Sprache** — `de_DE` ist du (informal), `de_DE_formal` ist
 *      Sie. Das ist die Einstellung, die er selbst in WP gewählt hat.
 *   3. **Wie er schreibt** — derselbe Text, der unter 1 zählt; hier nur betont,
 *      dass seine eigene Wortwahl das stärkste Signal ist.
 *   4. **Fragen.** Ist nichts davon eindeutig — vor allem: ist sein Material
 *      selbst gemischt („ein Text hat auch du und Sie mit drin") —, wird NICHT
 *      still geraten. Der Bau markiert es als `ask`, und der Agent fragt im
 *      Gespräch in einem Satz nach. Das gehört nicht in den Bau-Prompt, sondern
 *      vor den Gastgeber.
 *
 * Sprachen ohne diese Unterscheidung (Englisch) bekommen keine Regel — dort wäre
 * sie sinnlos und würde nur Platz im Auftrag verbrauchen.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Die Erkennungsmuster je Sprache.
 *
 * Bewusst knapp und eindeutig: lieber ein paar Treffer weniger als ein falscher.
 * Deutsch nutzt die Grossschreibung als Signal — „Sie" mitten im Satz ist die
 * Höflichkeitsform, „sie" ist die dritte Person. Am Satzanfang ist das nicht
 * unterscheidbar, deshalb wird dort gar nicht erst gezählt.
 *
 * @return array<string,array{formal:string,informal:string}>
 */
function wi_text_address_patterns() {
	$patterns = array(
		'de' => array(
			// Kein Satzanfang: davor muss ein Zeichen stehen, das kein Satzende ist.
			'formal'   => '/(?<![.!?\n]\s)(?<!^)\b(Sie|Ihnen|Ihre|Ihren|Ihrem|Ihres|Ihr)\b/u',
			'informal' => '/\b(du|dich|dir|dein|deine|deinen|deinem|deiner|deines)\b/iu',
		),
		'fr' => array(
			'formal'   => '/\b(vous|votre|vos)\b/iu',
			'informal' => '/\b(tu|toi|ton|ta|tes)\b/iu',
		),
		'es' => array(
			'formal'   => '/\b(usted|ustedes|su|sus)\b/iu',
			'informal' => '/\b(tú|tu|ti|tus|contigo)\b/iu',
		),
		'nl' => array(
			'formal'   => '/\b(u|uw)\b/u',
			'informal' => '/\b(je|jij|jou|jouw)\b/iu',
		),
		'it' => array(
			'formal'   => '/(?<![.!?\n]\s)(?<!^)\b(Lei|Suo|Sua)\b/u',
			'informal' => '/\b(tu|ti|tuo|tua)\b/iu',
		),
		'pt' => array(
			'formal'   => '/\b(você|vocês|seu|sua)\b/iu',
			'informal' => '/\b(tu|te|teu|tua)\b/iu',
		),
	);

	/**
	 * Erkennungsmuster für die Anrede erweitern oder ersetzen.
	 *
	 * @param array $patterns Muster je Sprachkürzel.
	 */
	return apply_filters( 'wi_text_address_patterns', $patterns );
}

/**
 * Hat diese Sprache überhaupt eine du/Sie-Unterscheidung?
 *
 * @param string $locale Sprachkürzel, z. B. de_DE.
 * @return bool
 */
function wi_text_address_language_has_forms( $locale ) {
	$short = strtolower( substr( (string) $locale, 0, 2 ) );

	return isset( wi_text_address_patterns()[ $short ] );
}

/**
 * Die Anrede bestimmen.
 *
 * @param string $material Das eigene Material des Gastgebers (Ernte, Dateien, Gespräch).
 * @param string $locale   Sprache der Kampagne. Leer = WordPress-Sprache (get_locale()).
 * @return array{form:string,source:string,formal_hits:int,informal_hits:int,mixed:bool,ask:bool}
 *         form: 'formal' | 'informal' | 'none' (Sprache kennt keine Unterscheidung)
 *         source: 'material' | 'locale' | 'ask'
 *         ask: true, wenn der Gastgeber gefragt werden sollte (gemischt/uneindeutig)
 */
function wi_text_address_form( $material, $locale = '' ) {
	$locale = (string) $locale;
	if ( '' === $locale ) {
		$locale = function_exists( 'get_locale' ) ? get_locale() : 'en_US';
	}
	$short  = strtolower( substr( $locale, 0, 2 ) );
	$all    = wi_text_address_patterns();

	if ( ! isset( $all[ $short ] ) ) {
		return array(
			'form'          => 'none',
			'source'        => 'locale',
			'formal_hits'   => 0,
			'informal_hits' => 0,
			'mixed'         => false,
			'ask'           => false,
		);
	}

	// Die Sprache gibt den Ausgangspunkt: `_formal` im Locale heisst siezen.
	$from_locale = ( false !== stripos( $locale, 'formal' ) ) ? 'formal' : 'informal';

	$material = trim( (string) $material );
	if ( '' === $material ) {
		return array(
			'form'          => $from_locale,
			'source'        => 'locale',
			'formal_hits'   => 0,
			'informal_hits' => 0,
			'mixed'         => false,
			'ask'           => false,
		);
	}

	$formal   = preg_match_all( $all[ $short ]['formal'], $material );
	$informal = preg_match_all( $all[ $short ]['informal'], $material );
	$formal   = is_int( $formal ) ? $formal : 0;
	$informal = is_int( $informal ) ? $informal : 0;

	$total = $formal + $informal;

	/**
	 * Wie viele Treffer nötig sind, damit das Material überhaupt mitredet.
	 * Unter drei ist es Zufall — ein einzelnes „Ihre Anmeldung" in einem
	 * Cookie-Hinweis soll nicht die Anrede einer ganzen Kampagne bestimmen.
	 * Drei reichen: eine echte Startseite oder eine Mail hat Dutzende.
	 *
	 * @param int $min Mindestzahl.
	 */
	$min = (int) apply_filters( 'wi_text_address_min_hits', 3 );

	if ( $total < $min ) {
		return array(
			'form'          => $from_locale,
			'source'        => 'locale',
			'formal_hits'   => $formal,
			'informal_hits' => $informal,
			'mixed'         => false,
			'ask'           => false,
		);
	}

	$leader = ( $formal >= $informal ) ? 'formal' : 'informal';
	$share  = max( $formal, $informal ) / $total;

	/**
	 * Ab welchem Anteil eine Form als eindeutig gilt. Darunter ist der Text
	 * gemischt — genau der Fall, den Tobias am 29.08. genannt hat: „vielleicht
	 * hat ein Text auch du und Sie mit drin". Dann wird NICHT still geraten:
	 * die Antwort ist `ask`, und der Agent fragt den Gastgeber.
	 *
	 * @param float $threshold Anteil zwischen 0.5 und 1.0.
	 */
	$threshold = (float) apply_filters( 'wi_text_address_clear_threshold', 0.8 );

	if ( $share < $threshold ) {
		return array(
			'form'          => $leader,
			'source'        => 'ask',
			'formal_hits'   => $formal,
			'informal_hits' => $informal,
			'mixed'         => true,
			'ask'           => true,
		);
	}

	return array(
		'form'          => $leader,
		'source'        => 'material',
		'formal_hits'   => $formal,
		'informal_hits' => $informal,
		'mixed'         => false,
		'ask'           => false,
	);
}

/**
 * Die Anrede-Regel als Zeile für den Auftrag an die schreibende KI.
 *
 * Immer auf Englisch — das ist die Sprache der Aufträge im ganzen Generator.
 *
 * @param array  $verdict   Rückgabe von wi_text_address_form().
 * @param string $lang_name Sprachname für die Formulierung, z. B. 'German'.
 * @return string Leerer String, wenn die Sprache keine Unterscheidung kennt.
 */
function wi_text_address_prompt_line( $verdict, $lang_name = '' ) {
	if ( ! is_array( $verdict ) || empty( $verdict['form'] ) || 'none' === $verdict['form'] ) {
		return '';
	}

	$formal = ( 'formal' === $verdict['form'] );
	$word   = $formal ? 'the FORMAL form of address' : 'the INFORMAL form of address';
	$hint   = $formal ? '(German: Sie/Ihnen/Ihr — French: vous — Spanish: usted)' : '(German: du/dich/dein — French: tu — Spanish: tú)';

	$line = '- FORM OF ADDRESS (hard): write every sentence of this page in ' . $word . ' ' . $hint
		. '. Never switch between forms inside the page, a heading, a bullet or a button label.';

	if ( ! empty( $verdict['mixed'] ) ) {
		// Der ehrliche Fall: das Material ist selbst uneinheitlich. Nicht so tun,
		// als wäre es klar — sagen, dass es gemischt ist, und trotzdem eine Wahl
		// verlangen. Ein Modell, das die Unsicherheit kennt, schwankt weniger.
		$line .= ' The host\'s own material mixes both forms ('
			. (int) $verdict['formal_hits'] . ' formal vs ' . (int) $verdict['informal_hits'] . ' informal), '
			. 'so it cannot decide this for you: pick the one named above and hold it everywhere.';
	} elseif ( 'material' === $verdict['source'] ) {
		$line .= ' This is the form the host uses in their own material — it is their voice, keep it.';
	}

	return $line . "\n";
}
