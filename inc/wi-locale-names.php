<?php
/**
 * Native language names, offline (2026-11-02).
 *
 * Warum diese Tabelle existiert: Das Webinar-Grid ([wi_grid], Startseite und Teilnehmer-Seiten)
 * druckte die Sprache jeder Kampagne, indem es PRO EINTRAG wp_get_available_translations() rief.
 * Das ist eine wp-admin-Funktion, die api.wordpress.org fragt; WordPress merkt sich nur ein
 * ERFOLGREICHES Ergebnis (3-h-Transient), einen Fehlschlag nicht. Gemessen auf dem
 * OpenLiteSpeed-VPS am 2026-11-02: 13 Eintraege x 2 Versuche x 3 s DNS-Timeout = 90 s, die
 * Startseite antwortete mit HTTP 000. Eine Seite, die ein Teilnehmer ansieht, darf nie auf einen
 * fremden Server warten, nur um einen Sprachnamen zu drucken.
 *
 * Die Tabelle ist dieselbe Auskunft, einmal von
 * https://api.wordpress.org/translations/core/1.0/ geholt (2026-11-02, 132 Sprachen) und als
 * Code mitgeliefert. Kein Netz, keine Wartezeit, keine Uebersetzung: Autonyme sind Daten, kein
 * gettext-Text. Aktualisieren: dieselbe Adresse holen, language => native_name einsetzen.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_locale_native_names' ) ) {
	/**
	 * Locale code => the language's own name, e.g. de_DE => Deutsch.
	 *
	 * @return array<string,string>
	 */
	function wi_locale_native_names() {
		static $map = null;
		if ( null === $map ) {
			$map = array(
			'af' => 'Afrikaans', 'am' => 'አማርኛ', 'ar' => 'العربية', 'arg' => 'Aragonés',
			'ary' => 'العربية المغربية', 'as' => 'অসমীয়া', 'az' => 'Azərbaycan dili', 'azb' => 'گؤنئی آذربایجان',
			'bel' => 'Беларуская мова', 'bg_BG' => 'Български', 'bn_BD' => 'বাংলা', 'bo' => 'བོད་ཡིག',
			'bs_BA' => 'Bosanski', 'ca' => 'Català', 'ca_valencia' => 'Català (Valencià)', 'ceb' => 'Cebuano',
			'ckb' => 'كوردی‎', 'cs_CZ' => 'Čeština', 'cy' => 'Cymraeg', 'da_DK' => 'Dansk',
			'de_AT' => 'Deutsch (Österreich)', 'de_CH' => 'Deutsch (Schweiz)', 'de_CH_informal' => 'Deutsch (Schweiz, Du)', 'de_DE' => 'Deutsch',
			'de_DE_formal' => 'Deutsch (Sie)', 'dsb' => 'Dolnoserbšćina', 'dzo' => 'རྫོང་ཁ', 'el' => 'Ελληνικά',
			'en_AU' => 'English (Australia)', 'en_CA' => 'English (Canada)', 'en_GB' => 'English (UK)', 'en_NZ' => 'English (New Zealand)',
			'en_US' => 'English', 'en_ZA' => 'English (South Africa)', 'eo' => 'Esperanto', 'es_AR' => 'Español de Argentina',
			'es_CL' => 'Español de Chile', 'es_CO' => 'Español de Colombia', 'es_CR' => 'Español de Costa Rica', 'es_DO' => 'Español de República Dominicana',
			'es_EC' => 'Español de Ecuador', 'es_ES' => 'Español', 'es_GT' => 'Español de Guatemala', 'es_MX' => 'Español de México',
			'es_PE' => 'Español de Perú', 'es_PR' => 'Español de Puerto Rico', 'es_UY' => 'Español de Uruguay', 'es_VE' => 'Español de Venezuela',
			'et' => 'Eesti', 'eu' => 'Euskara', 'fa_AF' => '(فارسی (افغانستان', 'fa_IR' => 'فارسی',
			'fi' => 'Suomi', 'fo' => 'Føroyskt', 'fr_BE' => 'Français de Belgique', 'fr_CA' => 'Français du Canada',
			'fr_FR' => 'Français', 'fur' => 'Friulian', 'fy' => 'Frysk', 'gd' => 'Gàidhlig',
			'gl_ES' => 'Galego', 'gu' => 'ગુજરાતી', 'haz' => 'هزاره گی', 'he_IL' => 'עִבְרִית',
			'hi_IN' => 'हिन्दी', 'hr' => 'Hrvatski', 'hsb' => 'Hornjoserbšćina', 'hu_HU' => 'Magyar',
			'hy' => 'Հայերեն', 'id_ID' => 'Bahasa Indonesia', 'is_IS' => 'Íslenska', 'it_IT' => 'Italiano',
			'ja' => '日本語', 'jv_ID' => 'Basa Jawa', 'ka_GE' => 'ქართული', 'kab' => 'Taqbaylit',
			'kir' => 'Кыргызча', 'kk' => 'Қазақ тілі', 'km' => 'ភាសាខ្មែរ', 'kn' => 'ಕನ್ನಡ',
			'ko_KR' => '한국어', 'lo' => 'ພາສາລາວ', 'lt_LT' => 'Lietuvių kalba', 'lv' => 'Latviešu valoda',
			'mk_MK' => 'Македонски јазик', 'ml_IN' => 'മലയാളം', 'mn' => 'Монгол', 'mr' => 'मराठी',
			'ms_MY' => 'Bahasa Melayu', 'my_MM' => 'ဗမာစာ', 'nb_NO' => 'Norsk bokmål', 'ne_NP' => 'नेपाली',
			'nl_BE' => 'Nederlands (België)', 'nl_NL' => 'Nederlands', 'nl_NL_formal' => 'Nederlands (Formeel)', 'nn_NO' => 'Norsk nynorsk',
			'oci' => 'Occitan', 'pa_IN' => 'ਪੰਜਾਬੀ', 'pcm' => 'Nigerian Pidgin', 'pl_PL' => 'Polski',
			'ps' => 'پښتو', 'pt_AO' => 'Português de Angola', 'pt_BR' => 'Português do Brasil', 'pt_PT' => 'Português',
			'pt_PT_ao90' => 'Português (AO90)', 'rhg' => 'Ruáinga', 'ro_RO' => 'Română', 'ru_RU' => 'Русский',
			'sah' => 'Сахалыы', 'si_LK' => 'සිංහල', 'sk_SK' => 'Slovenčina', 'skr' => 'سرائیکی',
			'sl_SI' => 'Slovenščina', 'snd' => 'سنڌي', 'sq' => 'Shqip', 'sr_RS' => 'Српски језик',
			'sv_SE' => 'Svenska', 'sw' => 'Kiswahili', 'szl' => 'Ślōnskŏ gŏdka', 'ta_IN' => 'தமிழ்',
			'ta_LK' => 'தமிழ்', 'tah' => 'Reo Tahiti', 'te' => 'తెలుగు', 'th' => 'ไทย',
			'tl' => 'Tagalog', 'tr_TR' => 'Türkçe', 'tt_RU' => 'Татар теле', 'ug_CN' => 'ئۇيغۇرچە',
			'uk' => 'Українська', 'ur' => 'اردو', 'uz_UZ' => 'O‘zbekcha', 'vi' => 'Tiếng Việt',
			'yor' => 'Yorùbá', 'zh_CN' => '简体中文', 'zh_HK' => '香港中文', 'zh_TW' => '繁體中文',
			);
		}

		return $map;
	}
}

if ( ! function_exists( 'wi_locale_native_name' ) ) {
	/**
	 * The language's own name for a locale, or '' when the code is unknown.
	 *
	 * Accepts the shapes real data carries: a full locale (de_DE, de-CH), a bare language (bg,
	 * es) and a region WordPress itself does not ship (de_LU). A bare language resolves to the
	 * shortest name among its variants, so "es" reads "Español", not "Español de Argentina".
	 *
	 * @param string $locale Locale code.
	 * @return string Native name, or '' when nothing matches.
	 */
	function wi_locale_native_name( $locale ) {
		$locale = str_replace( '-', '_', trim( (string) $locale ) );
		if ( '' === $locale ) {
			return '';
		}

		$map = wi_locale_native_names();
		if ( isset( $map[ $locale ] ) ) {
			return (string) $map[ $locale ];
		}
		foreach ( $map as $code => $name ) {
			if ( 0 === strcasecmp( $code, $locale ) ) {
				return (string) $name;
			}
		}

		// Bare language or unknown region: the same language must still read as itself.
		$lang = strtolower( (string) preg_replace( '/[^A-Za-z].*$/', '', $locale ) );
		if ( '' === $lang ) {
			return '';
		}
		// A bare language whose name is a choice, not a tie: Chinese reads as Simplified for the
		// large majority of visitors, so it is stated here instead of falling out of a length
		// comparison. Add a line only where the generic reading is genuinely contested.
		$preferred = array( 'zh' => 'zh_CN' );
		if ( isset( $preferred[ $lang ], $map[ $preferred[ $lang ] ] ) ) {
			return (string) $map[ $preferred[ $lang ] ];
		}
		$best_key  = '';
		$best_name = '';
		foreach ( $map as $code => $name ) {
			if ( false !== strpos( $code, '_formal' ) || false !== strpos( $code, '_informal' ) ) {
				continue;
			}
			$code_lang = strtolower( (string) preg_replace( '/[^A-Za-z].*$/', '', $code ) );
			if ( $code_lang !== $lang ) {
				continue;
			}
			if ( '' === $best_name || strlen( $name ) < strlen( $best_name ) || ( strlen( $name ) === strlen( $best_name ) && strcmp( $code, $best_key ) < 0 ) ) {
				$best_key  = $code;
				$best_name = (string) $name;
			}
		}

		return $best_name;
	}
}
