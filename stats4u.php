<?php
/**
 * Plugin Name:       Stats4U
 * Plugin URI:        https://github.com/LW-IT-Solutions/Stats4U-Wordpress
 * Description:       Puts a Stats4U visitor counter on your site. Paste the code from stats4u.net, choose where it appears and, if you use a consent banner, let it decide when the counter loads.
 * Version:           1.9.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            LW IT Solutions Company
 * Author URI:        https://www.stats4u.net/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stats4u
 *
 * WAS DIESES PLUGIN TUT UND WAS NICHT
 *
 * Es setzt das offizielle Skript von stats4u.net auf die Seite - dasselbe
 * <script src=".../s4u.js" data-id ...>, das der Assistent dort ausgibt, mit
 * allen Angaben daraus. s4u.js zeichnet den Zaehler genau dort, wo es steht.
 * Kein eigener Endpunkt und keine eigene Tabelle. Optional meldet shop.php
 * bestaetigte WooCommerce-Zahlungen und Erstattungen vom Server an Stats4U;
 * Bestellmetadaten halten die Referenz und begrenzte Wiederholungen fest.
 *
 * BIS 1.4.0 WAR ES NUR DAS BILD. Leichter (ein Abruf statt drei), aber die
 * Statistik bekam damit fast nichts: keine Seitenadresse (der Browser schickt
 * an eine fremde Herkunft nur den Ursprung), keine Herkunft des Besuchers,
 * keine Verweildauer und Scrolltiefe, kein "jetzt online", keine Ereignisse.
 * Das alles traegt s4u.js.
 *
 * Mit Consent-Werkzeug steht am Platz des Zaehlers ein leerer Platzhalter,
 * und ein Einzeiler setzt das Skript hinein, sobald das Werkzeug ihn nach der
 * Einwilligung ausfuehrt.
 *
 * Den Verweis auf die Statistikseite setzt s4u.js von sich aus, also der
 * Dienst und nicht das Plugin - wordpress.org, Richtlinie 10: "Services are
 * permitted to brand their output as they see fit, provided the code is
 * handled in the service and not the plugin." Steht der Zaehler auf
 * stats4u.net auf "nicht oeffentlich", verweist s4u.js auf die Startseite
 * statt auf die Statistik. (1.2.0 bis 1.4.0 setzte das Plugin den Verweis
 * selbst - dort ab Werk aus.)
 *
 * WARUM DIE ZEICHENKETTEN ENGLISCH SIND
 *
 * Bis 1.0.0 standen sie auf Deutsch, und WordPress zeigte sie deshalb auf
 * JEDEM Blog auf Deutsch. WordPress uebersetzt nur weg VON der Quellsprache,
 * und die ist per Uebereinkunft Englisch.
 *
 * Uebersetzt wird seit 1.6.0 auf translate.wordpress.org: WordPress holt die
 * Sprachpakete nach wp-content/languages/plugins/ und laedt sie von selbst.
 * Das Plugin bringt keine Sprachdateien mit.
 *
 * AUSGABE: jeder Wert wird beim Ausgeben maskiert (esc_html, esc_attr,
 * esc_url, wp_kses, wp_print_script_tag). Fremdes HTML gibt das Plugin nie
 * selbst aus - den Zaehler hinter den Seitenfuss setzt der Rueckruf eines
 * Ausgabepuffers (stats4u_puffer_zurueck).
 */

if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/shop.php';

// Beim Deaktivieren keine geplanten Wiederholungen der Shop-Meldungen
// zuruecklassen; fehlgeschlagene Bestellungen bleiben in der Liste und lassen
// sich spaeter mit "Retry failed reports" erneut senden.
register_deactivation_hook(__FILE__, 'stats4u_deaktivieren');
function stats4u_deaktivieren() {
    wp_unschedule_hook('stats4u_shop_retry');
}

const STATS4U_OPTION  = 'stats4u_einstellungen';
const STATS4U_VERSION = '1.9.1';
/** Das offizielle Zaehlerskript - dasselbe, das der Assistent auf stats4u.net ausgibt. */
const STATS4U_SKRIPT  = 'https://www.stats4u.net/s4u.js';
/** Wohin das Feedback-Formular schickt - aus dem Browser, nie vom Server. */
const STATS4U_RUECKMELDUNG = 'https://www.stats4u.net/index.php?action=wpfeedback';
/** Wo "neue Zaehlernummer anfordern" eine freie Nummer holt - ebenfalls aus dem Browser. */
const STATS4U_NEUE_NUMMER = 'https://www.stats4u.net/index.php?action=wpneu';

/** Die 19 Sprachen von stats4u.net - dieselben wie die Oberflaeche dort. */
function stats4u_sprachen() {
    return array('pl', 'en', 'de', 'es', 'fr', 'it', 'pt', 'ru', 'uk', 'zh', 'ja',
                 'nl', 'ko', 'bg', 'ro', 'id', 'ar', 'tr', 'cs');
}

/**
 * Die Vorgaben.
 *
 * platz 'unter' ist neu ab 1.4.0 die Vorgabe: wer einen Zaehler einfuegt,
 * will ihn sehen. Bestehende Installationen behalten ihre Wahl (siehe
 * stats4u_einstellungen()).
 */
function stats4u_vorgaben() {
    return array(
        'id'            => '',
        'style'         => '950',
        // Was der Assistent auf stats4u.net sonst noch in die Bildadresse
        // schreibt (Form, Palette, Farben ...) - aus dem eingefuegten Code.
        'params'        => array('form' => 'pill', 'pal' => 'mint'),
        'gr'            => 100,
        'sprache'       => '',
        'dark'          => 'auto',
        'metrik'        => '',
        // 1.2.0 bis 1.4.0: Schalter fuer den Verweis. Seit 1.5.0 setzt ihn
        // s4u.js selbst; der Wert bleibt nur, damit alte Einstellungen lesbar
        // bleiben.
        'link'          => 0,
        // Aus dem Skript-Code des Assistenten (1.5.0): data-private,
        // data-alias (beide nur fuer das Linkziel) und data-screen (Bildschirm,
        // Fenster und Pixelverhaeltnis beim Verlassen mitmessen - nur, wenn
        // der Betreiber es dort angehakt hat).
        'privat'        => 0,
        'alias'         => '',
        'schirm'        => 0,
        'platz'         => 'unter',
        'ausrichtung'   => 'center',
        'wo'            => 'alle',
        'consent'       => '',
        'consent_wert'  => '',
        'consent_eigen' => '',
    );
}

function stats4u_einstellungen() {
    $e = get_option(STATS4U_OPTION);
    $e = is_array($e) ? $e : array();

    // Bis 1.3.1 standen form und pal einzeln da und der Fuss war ein Haken.
    if (!isset($e['params'])) {
        $e['params'] = array();
        if (!isset($e['style']) || $e['style'] === '950') {
            foreach (array('form', 'pal') as $k) {
                if (!empty($e[$k])) { $e['params'][$k] = (string) $e[$k]; }
            }
        }
    }
    if (!isset($e['platz']) && isset($e['fuss'])) {
        $e['platz'] = empty($e['fuss']) ? 'aus' : 'unter';
    }
    unset($e['form'], $e['pal'], $e['fuss'], $e['code']);
    if (!is_array($e['params'])) { $e['params'] = array(); }

    return wp_parse_args($e, stats4u_vorgaben());
}

// --- Den Code von stats4u.net lesen -------------------------------------------
//
// Auf stats4u.net bekommt man HTML, BBCode, Markdown, eine Bildadresse oder den
// Skript-Einbau. Bis 1.3.x wollte das Plugin trotzdem nur die Nummer - und dazu
// Form und Palette von Hand abgetippt. Jetzt wird eingefuegt, was man kopiert
// hat, und alles, was der Assistent eingestellt hat, kommt mit.

/** Welche Parameter aus dem Code uebernommen werden (js/start.js, wizParams). */
function stats4u_param_namen() {
    return array(
        // 950 als SVG
        'form', 'pal', 'c1', 'c2', 'spark', 'el', 't',
        // 950 als klassisches Bild
        'format', 'size', 'bgmode', 'bgcolor1', 'bgcolor2', 'bgvorlage', 'custom_title',
        'rahmenaus', 'rahmencol', 'textcolor1', 'textcolor2', 'textcolor3', 'textfont', 'nocount',
        // Flaggenzaehler
        'layout', 'ausrichtung', 'bgcolor', 'border', 'bordercolor', 'countrycode', 'flag',
        'groesse', 'header', 'txtcolor',
        // Kartenzaehler als Bild
        'kopf', 'orte', 'skala', 'tage', 'zahlen', 'bg',
    );
}

function stats4u_params_saeubern($p) {
    $aus = array();
    foreach ((array) $p as $k => $v) {
        $k = strtolower((string) $k);
        if (is_array($v) || !in_array($k, stats4u_param_namen(), true)) { continue; }
        $v = (string) $v;
        if ($k === 't' || $k === 'custom_title') {
            $v = mb_substr(sanitize_text_field($v), 0, 60);
        } else {
            $v = substr(preg_replace('/[^A-Za-z0-9_,.#-]/', '', $v), 0, 40);
        }
        if ($v !== '') { $aus[$k] = $v; }
    }
    return $aus;
}

function stats4u_groesse($g) {
    $g = (int) $g;
    return ($g >= 25 && $g <= 400) ? $g : 100;
}

/**
 * Liest einen eingefuegten Code. Rueckgabe: id, style, params, fehler - und
 * dark/gr/metrik/sprache nur dann, wenn der Code sie festlegt.
 *
 * fehler: '' | 'skript' (Globus/Karte als Skript) | 'alias' (/live/<name>
 * ohne Nummer) | 'unbekannt'.
 */
function stats4u_code_lesen($roh) {
    $t = trim(html_entity_decode((string) $roh, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $aus = array('id' => '', 'style' => '', 'params' => array(), 'fehler' => '');
    $query = null;

    if (preg_match('~(?:globe|karte)\.js~i', $t)) {
        $aus['fehler'] = 'skript';
        return $aus;
    }
    if (preg_match('~/c/([0-9]{1,12})-([0-9a-z_]{1,24})\.[a-z]{2,4}(\?[^\s"\'<>\[\]()]*)?~i', $t, $m)) {
        // Bildadresse - in <img>, BBCode, Markdown oder allein.
        $aus['id']    = $m[1];
        $aus['style'] = strtolower($m[2]);
        $query        = isset($m[3]) ? substr($m[3], 1) : '';
    } elseif (preg_match('~[?&]s4uid=([0-9]{1,12})(?![0-9])~', $t, $m)) {
        // Die alte Langform ?action=pic&s4uid=...
        $aus['id'] = $m[1];
        if (preg_match('~[?&]s4ustyleid=([0-9a-z_]{1,24})~i', $t, $s)) { $aus['style'] = strtolower($s[1]); }
        $query = preg_match('~\?([^\s"\'<>\[\]()]*)~', $t, $q) ? $q[1] : '';
    } elseif (preg_match('~s4u\.js~i', $t) && preg_match('~data-id\s*=\s*["\']?([0-9]{1,12})~i', $t, $m)) {
        // Der Skript-Einbau: <script src=".../s4u.js" data-id data-style data-params ...>
        $aus['id'] = $m[1];
        if (preg_match('~data-style\s*=\s*["\']?([0-9a-z_]{1,24})~i', $t, $s)) { $aus['style'] = strtolower($s[1]); }
        $query = '';
        if (preg_match('~data-params\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~i', $t, $q)) {
            $query = $q[1] !== '' ? $q[1] : ($q[2] ?? '');
        }
        if (preg_match('~data-metric\s*=\s*["\']?unique~i', $t)) { $query .= ($query === '' ? '' : '&') . 'm=uniq'; }
        // Was nur der Skript-Code kennt - wie s4u.js selbst es liest.
        $aus['privat'] = preg_match('~data-private\s*=\s*["\']?true~i', $t) ? 1 : 0;
        $aus['alias']  = preg_match('~data-alias\s*=\s*["\']?([a-z0-9_-]{1,40})~i', $t, $a) ? strtolower($a[1]) : '';
        $aus['schirm'] = preg_match('~data-screen\s*=\s*["\']?(?:1|true|on|yes)\b~i', $t) ? 1 : 0;
        // Feste Sprache der Beschriftung - im Skript-Code data-lang, in der
        // Bildadresse cl= (unten). Steht im Feld der Einstellungsseite.
        if (preg_match('~data-lang\s*=\s*["\']?([a-z]{2})(?![a-z])~i', $t, $l) && in_array(strtolower($l[1]), stats4u_sprachen(), true)) {
            $aus['sprache'] = strtolower($l[1]);
        }
    } elseif (preg_match('~/live/([0-9]{1,12})(?![0-9a-z_-])~i', $t, $m)) {
        // Nur die Statistikseite - Nummer ja, Entwurf nein.
        $aus['id'] = $m[1];
    } elseif (preg_match('~^#?\s*([0-9]{1,12})$~', $t, $m)) {
        $aus['id'] = $m[1];
    } else {
        $aus['fehler'] = preg_match('~/live/[a-z]~i', $t) ? 'alias' : 'unbekannt';
        return $aus;
    }

    if ($query !== null && $query !== '') {
        parse_str($query, $roh_p);
        $aus['params'] = stats4u_params_saeubern($roh_p);
        if (isset($roh_p['gr']) && !is_array($roh_p['gr'])) { $aus['gr'] = stats4u_groesse($roh_p['gr']); }
        if (($roh_p['m'] ?? '') === 'uniq') { $aus['metrik'] = 'uniq'; }
        if (isset($roh_p['cl']) && in_array($roh_p['cl'], stats4u_sprachen(), true)) { $aus['sprache'] = $roh_p['cl']; }
        if (isset($roh_p['dark']) && in_array($roh_p['dark'], array('auto', '1', '0'), true)) { $aus['dark'] = $roh_p['dark']; }
    }
    // Der Assistent laesst dark weg, wenn "hell" gewaehlt ist.
    if (!isset($aus['dark']) && $aus['style'] === '950' && $query !== null) { $aus['dark'] = '0'; }
    if (!isset($aus['metrik']) && $query !== null) { $aus['metrik'] = ''; }
    // Und gr nur, wenn die Groesse nicht 100 ist (js/start.js, grParam()) -
    // sonst behielte ein neuer Code die Groesse des alten.
    if (!isset($aus['gr']) && $query !== null) { $aus['gr'] = 100; }
    return $aus;
}

function stats4u_fehlertext($fehler) {
    if ($fehler === 'skript') {
        return __('This is a globe or map widget. The plugin shows image counters - pick an image design on stats4u.net.', 'stats4u');
    }
    if ($fehler === 'alias') {
        return __('This is a link to a statistics page with a custom name. Paste the counter code instead - or just the counter number.', 'stats4u');
    }
    return __('No Stats4U counter found in what you pasted. Paste the code from stats4u.net - or just the counter number.', 'stats4u');
}

// --- Consent -----------------------------------------------------------------
//
// Drei Wege, je nachdem, was das Werkzeug kann - immer der sicherste, den es
// dokumentiert:
//
// 'skript': Das Werkzeug schaltet ein Inline-Skript frei (type="text/plain"
//           o. ae. plus sein Attribut). Am Platz des Zaehlers steht ein leerer
//           Platzhalter, ein Einzeiler setzt s4u.js hinein - und den fuehrt
//           das Werkzeug erst nach der Einwilligung aus.
// 'extern': Wie 'skript', aber das Werkzeug gibt nur Skripte mit eigener
//           Adresse frei (CookieYes, Osano, Cookie Information, Civic): dann
//           ist der Einzeiler freigabe.js. {freigabe} = deren Adresse; wo es
//           nicht steht, kommt sie in src.
// 'api':    Das Werkzeug sperrt nichts, sagt aber, ob eingewilligt ist. Ein
//           kleines Skript fragt nach und horcht auf die Aenderung - und laedt
//           NUR bei ausdruecklicher Zustimmung. Im Zweifel bleibt es aus.
//
// Bis 1.4.0 schalteten acht Werkzeuge ein <img> selbst frei ('img'). Seit
// 1.5.0 ist der Zaehler s4u.js, also gilt fuer sie ihre Skript-Sperre - fuer
// Cookie Information und Civic 9 nur mit Adresse (Recherche vom 24.09.2026:
// ein Inline-Skript mit data-category-consent entfernt Cookie Information
// ungelaufen; Civic 9 kennt nur data-src). Das s4u.js selbst sperrt keiner der
// Wege: so kommt es in jedem Fall mit allen Angaben an seinen Platz.
//
// {wert} ist Kategorie, Zweck oder Dienst im Werkzeug, {src} die Adresse.
// Grundlage: Recherche in den Dokumentationen und im ausgelieferten Code der
// Werkzeuge vom 24.09.2026. Nicht aufgenommen: Beautiful Cookie Banner (kennt
// ab Werk keine Statistik-Kategorie), TrustArc (braucht das Integration
// Studio), InMobi/Sourcepoint/TCF (Stats4U ist kein Anbieter der Liste),
// Google Consent Mode (von aussen nicht lesbar).
//
// 'art' der Erklaerung fuer den Betreiber: kategorie | dienst | pflicht
// (pflicht = das Werkzeug vergibt die Kennung je Seite, ohne sie kein Laden).

function stats4u_cmps() {
    return array(
        // --- schalten ein gesperrtes Inline-Skript frei ---------------------
        // consented.eu: der dokumentierte Weg fuer Skripte. NICHT das s4u.js
        // selbst mit data-consented-src sperren - applyConsent() nimmt jedes
        // script[type="text/plain"][data-consented] in Schritt 1 als
        // Inline-Skript (src nur aus dem Attribut src) und ersetzt es durch
        // ein leeres, bevor Schritt 3 data-consented-src liest (cmp.js,
        // nachgelesen am 24.09.2026).
        'consented' => array('name' => 'consented.eu', 'weg' => 'skript', 'wert' => 'stats4u', 'art' => 'dienst',
            'attr' => array('type' => 'text/plain', 'data-consented' => '{wert}')),
        'cookiebot' => array('name' => 'Cookiebot', 'weg' => 'skript', 'wert' => 'statistics', 'art' => 'kategorie',
            'attr' => array('type' => 'text/plain', 'data-cookieconsent' => '{wert}'),
            'plugins' => array('cookiebot/cookiebot.php')),
        'klaro' => array('name' => 'Klaro!', 'weg' => 'skript', 'wert' => 'stats4u', 'art' => 'dienst',
            'attr' => array('type' => 'text/plain', 'data-type' => 'text/javascript', 'data-name' => '{wert}')),
        'termly' => array('name' => 'Termly', 'weg' => 'skript', 'wert' => 'analytics', 'art' => 'kategorie',
            'attr' => array('type' => 'text/plain', 'data-categories' => '{wert}'),
            'plugins' => array('uk-cookie-consent/uk-cookie-consent.php')),
        'iubenda' => array('name' => 'iubenda', 'weg' => 'skript', 'wert' => '4', 'art' => 'kategorie',
            'attr' => array('type' => 'text/plain', 'class' => '_iub_cs_activate', 'data-iub-purposes' => '{wert}'),
            'plugins' => array('iubenda-cookie-law-solution/iubenda_cookie_solution.php')),
        'cookiescript' => array('name' => 'Cookie-Script', 'weg' => 'skript', 'wert' => 'performance', 'art' => 'kategorie',
            'attr' => array('type' => 'text/plain', 'data-cookiescript' => 'accepted', 'data-cookiecategory' => '{wert}'),
            'plugins' => array('cookie-script-com/index.php')),
        'complianz' => array('name' => 'Complianz', 'weg' => 'skript', 'wert' => 'statistics', 'art' => 'kategorie',
            'attr' => array('type' => 'text/plain', 'data-category' => '{wert}'),
            'plugins' => array('complianz-gdpr/complianz-gpdr.php', 'complianz-gdpr-premium/complianz-gpdr-premium.php')),
        'usercentrics' => array('name' => 'Usercentrics', 'weg' => 'skript', 'wert' => 'Stats4U', 'art' => 'dienst',
            'attr' => array('type' => 'text/plain', 'data-usercentrics' => '{wert}')),
        'onetrust' => array('name' => 'OneTrust / CookiePro', 'weg' => 'skript', 'wert' => 'C0002', 'art' => 'kategorie',
            'attr' => array('type' => 'text/plain', 'class' => 'optanon-category-{wert}'),
            'plugins' => array('cookiepro/class-cookiepro.php')),
        'cookieyes_alt' => array('name' => 'CookieYes (legacy mode)', 'weg' => 'skript', 'wert' => 'analytics', 'art' => 'kategorie',
            'attr' => array('type' => 'text/plain', 'data-cli-class' => 'cli-blocker-script', 'data-cli-script-type' => '{wert}',
                            'data-cli-block' => 'true', 'data-cli-element-position' => 'body')),
        'cookieadmin' => array('name' => 'CookieAdmin', 'weg' => 'skript', 'wert' => 'analytics', 'art' => 'kategorie',
            'attr' => array('type' => 'text/plain', 'data-cookieadmin-category' => '{wert}'),
            'plugins' => array('cookieadmin/cookieadmin.php')),
        'cookiefirst' => array('name' => 'CookieFirst', 'weg' => 'skript', 'wert' => 'performance', 'art' => 'kategorie',
            'attr' => array('type' => 'text/plain', 'data-cookiefirst-category' => '{wert}'),
            'plugins' => array('cookiefirst-gdpr-cookie-consent-banner/cookiefirst-plugin.php')),
        'cookiehub' => array('name' => 'CookieHub', 'weg' => 'skript', 'wert' => 'analytics', 'art' => 'kategorie',
            'attr' => array('type' => 'text/plain', 'data-consent' => '{wert}'),
            'plugins' => array('cookiehub/cookiehub.php')),
        'cookieconsent' => array('name' => 'CookieConsent 3 (orestbida)', 'weg' => 'skript', 'wert' => 'analytics', 'art' => 'kategorie',
            'attr' => array('type' => 'text/plain', 'data-category' => '{wert}')),
        'consentmanager' => array('name' => 'consentmanager', 'weg' => 'skript', 'wert' => '', 'art' => 'pflicht',
            'attr' => array('type' => 'text/plain', 'class' => 'cmplazyload', 'data-cmp-purpose' => '{wert}'),
            'plugins' => array('consent-manager/consentmanager.php')),
        'ccm19' => array('name' => 'CCM19', 'weg' => 'skript', 'wert' => '', 'art' => 'pflicht',
            'attr' => array('type' => 'text/x-ccm-loader', 'data-ccm-loader-group' => '{wert}'),
            'plugins' => array('ccm19-integration/ccm19-integration.php')),
        'didomi' => array('name' => 'Didomi', 'weg' => 'skript', 'wert' => '', 'art' => 'pflicht',
            'attr' => array('type' => 'didomi/javascript', 'data-purposes' => '{wert}')),
        // --- sperren nur Skripte mit eigener Adresse --------------------------
        'cookieyes' => array('name' => 'CookieYes', 'weg' => 'extern', 'wert' => 'analytics', 'art' => 'kategorie',
            'attr' => array('data-cookieyes' => 'cookieyes-{wert}'),
            'plugins' => array('cookie-law-info/cookie-law-info.php')),
        'osano' => array('name' => 'Osano', 'weg' => 'extern', 'wert' => 'ANALYTICS', 'art' => 'kategorie',
            'attr' => array('data-osano' => '{wert}')),
        'cookieinformation' => array('name' => 'Cookie Information', 'weg' => 'extern', 'wert' => 'cookie_cat_statistic', 'art' => 'kategorie',
            'attr' => array('src' => '', 'data-consent-src' => '{freigabe}', 'data-category-consent' => '{wert}'),
            'plugins' => array('cookie-information-consent-solution/plugin.php')),
        'civic' => array('name' => 'Civic Cookie Control (9.5+)', 'weg' => 'extern', 'wert' => 'analytics', 'art' => 'dienst',
            'attr' => array('data-src' => '{freigabe}', 'data-cc-category' => '{wert}'),
            'plugins' => array('civic-cookie-control-8/cookiecontrol-settings.php')),
        // --- sagen nur, ob eingewilligt ist ------------------------------------
        'wpconsent' => array('name' => 'WP Consent API', 'weg' => 'api', 'wert' => 'statistics', 'art' => 'kategorie',
            'plugins' => array('wp-consent-api/wp-consent-api.php')),
        'borlabs' => array('name' => 'Borlabs Cookie 3', 'weg' => 'api', 'wert' => 'statistics', 'art' => 'kategorie',
            'plugins' => array('borlabs-cookie/borlabs-cookie.php')),
        'realcookiebanner' => array('name' => 'Real Cookie Banner', 'weg' => 'api', 'wert' => 'stats4u', 'art' => 'dienst',
            'plugins' => array('real-cookie-banner/index.php', 'real-cookie-banner-pro/index.php')),
        'moove' => array('name' => 'GDPR Cookie Compliance (Moove)', 'weg' => 'api', 'wert' => 'thirdparty', 'art' => 'kategorie',
            'plugins' => array('gdpr-cookie-compliance/moove-gdpr.php')),
        'humanity' => array('name' => 'Cookie Compliance (Hu-manity.co)', 'weg' => 'api', 'wert' => '3', 'art' => 'kategorie',
            'plugins' => array('cookie-notice/cookie-notice.php')),
        'axeptio' => array('name' => 'Axeptio', 'weg' => 'api', 'wert' => 'stats4u', 'art' => 'dienst',
            'plugins' => array('axeptio-sdk-integration/axeptio-wordpress-plugin.php')),
    );
}

/**
 * Das Nachfrage-Skript der Werkzeuge mit Weg 'api'. k = Kategorie/Dienst,
 * an() = die Adressen setzen. Jede Fassung laedt nur bei ausdruecklicher
 * Zustimmung; wo die Schnittstelle fehlt, passiert nichts (Zaehler bleibt aus).
 */
function stats4u_api_js($cmp_id) {
    switch ($cmp_id) {
        case 'wpconsent':
            // Ohne gesetzten Consent-Typ antwortet wp_has_consent() mit true -
            // auch fuer Besucher, die abgelehnt haben (CookieYes, Hu-manity im
            // Banner-Modus, CookieAdmin). Deshalb erst den Typ pruefen.
            return "function ja(){var t=window.wp_consent_type||window.wp_fallback_consent_type;return !!t&&typeof window.wp_has_consent==='function'&&window.wp_has_consent(k);}"
                 . "if(ja()){an();return;}"
                 . "document.addEventListener('wp_listen_for_consent_change',function(e){if(e.detail&&e.detail[k]==='allow'&&ja()){an();}});"
                 . "document.addEventListener('wp_consent_type_defined',function(){if(ja()){an();}});";
        case 'borlabs':
            // Borlabs ist ein ES-Modul und existiert beim Lesen der Seite noch
            // nicht; handle-unblock kommt beim Start, consent-saved bei Aenderung.
            return "function ja(){var b=window.BorlabsCookie;return !!(b&&b.Consents&&b.Consents.hasConsentForServiceGroup(k));}"
                 . "function pr(){if(ja()){an();}}"
                 . "window.addEventListener('borlabs-cookie-handle-unblock',pr);"
                 . "window.addEventListener('borlabs-cookie-consent-saved',function(){setTimeout(pr,0);});pr();";
        case 'realcookiebanner':
            // consent() loest SOFORT auf, wenn es den Dienst nicht gibt - deshalb
            // danach consentSync(k).cookie !== null pruefen.
            return "var a=window.consentApi;if(!a||typeof a.consent!=='function'){return;}"
                 . "a.consent(k).then(function(){var r=a.consentSync(k);if(r&&r.cookie!==null&&r.cookieOptIn===true){an();}})['catch'](function(){});";
        case 'moove':
            // Kein Ereignis bei Zustimmung: das Cookie lesen, zwei Minuten lang
            // alle zwei Sekunden. Werte sind '1'/'0'.
            // document.cookie kann werfen (abgeschottete Rahmen) - dann: keine Zustimmung.
            return "function ja(){var v='',d=null;try{v=(document.cookie.split('; ').filter(function(c){return c.indexOf('moove_gdpr_popup=')===0;})[0]||'').slice(17);"
                 . "d=v?JSON.parse(decodeURIComponent(v)):null;}catch(e){}return !!d&&String(d[k])==='1';}"
                 . "var n=0;(function pr(){if(ja()){an();return;}if(++n<60){setTimeout(pr,2000);}})();";
        case 'humanity':
            // hu-consent: {consent, categories}; set-consent.hu bei jeder
            // Entscheidung, mit derselben Form im detail.
            return "var r='',c=null;try{r=(document.cookie.split('; ').filter(function(c){return c.indexOf('hu-consent=')===0;})[0]||'').slice(11);}catch(e){}"
                 . "try{c=JSON.parse(r);}catch(e){try{c=JSON.parse(decodeURIComponent(r));}catch(e2){}}"
                 . "if(c&&c.consent===true&&c.categories&&c.categories[k]===true){an();return;}"
                 . "document.addEventListener('set-consent.hu',function(e){if(e.detail&&e.detail.categories&&e.detail.categories[k]===true){an();}});";
        case 'axeptio':
            // cookies:complete wird nachgereicht, auch wenn das SDK schon lief.
            return "window._axcb=window._axcb||[];window._axcb.push(function(sdk){sdk.on('cookies:complete',function(c){if(c&&c[k]===true){an();}});});";
    }
    return '';
}

function stats4u_cmp($e) {
    $k = (string) $e['consent'];
    if ($k === '') { return null; }
    if ($k === 'eigen') {
        return array('name' => 'custom', 'weg' => 'skript', 'wert' => '', 'art' => 'kategorie',
                     'attr' => stats4u_eigene_attribute($e['consent_eigen']));
    }
    $alle = stats4u_cmps();
    return isset($alle[$k]) ? $alle[$k] : null;
}

function stats4u_consent_wert($e, $cmp) {
    $w = trim((string) $e['consent_wert']);
    return $w !== '' ? $w : (string) ($cmp['wert'] ?? '');
}

/**
 * Eigene Attribute fuer ein Werkzeug, das nicht in der Liste steht, z. B.
 * data-cookieconsent="statistics". Erlaubt sind data-*, class und type -
 * mehr braucht keine Skript-Sperre, und ein onload= hat hier nichts verloren.
 */
function stats4u_eigene_attribute($roh) {
    $aus = array('type' => 'text/plain');
    if (preg_match_all('/([a-zA-Z][a-zA-Z0-9_.:-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/', (string) $roh, $m, PREG_SET_ORDER)) {
        foreach ($m as $a) {
            $name = strtolower($a[1]);
            if (!preg_match('/^(data-[a-z0-9_.:-]+|class|type)$/', $name)) { continue; }
            $wert = $a[2] !== '' ? $a[2] : ((isset($a[3]) && $a[3] !== '') ? $a[3] : ($a[4] ?? ''));
            $aus[$name] = substr(preg_replace('/[^A-Za-z0-9 _.:\/,#-]/', '', $wert), 0, 80);
        }
    }
    return $aus;
}

function stats4u_eigene_attribute_text($roh) {
    $teile = array();
    foreach (stats4u_eigene_attribute($roh) as $k => $v) { $teile[] = $k . '="' . $v . '"'; }
    return implode(' ', $teile);
}

/** Merkt sich, ob auf der Seite ein Zaehler auf den Einzeiler wartet. */
function stats4u_wartet($setzen = null) {
    static $wartet = false;
    if ($setzen !== null) { $wartet = (bool) $setzen; }
    return $wartet;
}

// --- Das Bild ------------------------------------------------------------------

/** Die Sprache der Beschriftung; '' = wie auf stats4u.net eingestellt. */
function stats4u_cl($e) {
    $s = (string) $e['sprache'];
    if ($s === 'site') {
        // Mehrsprachige Seiten (Polylang, WPML) setzen das Gebietsschema je
        // Seite - der Zaehler spricht dann die Sprache der gerade gelesenen.
        $s = strtolower(substr(determine_locale(), 0, 2));
    }
    return in_array($s, stats4u_sprachen(), true) ? $s : '';
}

/**
 * Die Bildadresse - nur noch fuer die Vorschau (Einstellungsseite, Editor).
 * Die kurze Form mit Endung, damit sie auch dort durchgeht, wo eine Adresse
 * ohne Endung nicht als Bild angenommen wird. Auf der Seite zeichnet s4u.js.
 */
function stats4u_bildadresse($e, $nurAnzeigen = false) {
    $url = 'https://www.stats4u.net/c/' . rawurlencode($e['id']) . '-' . rawurlencode($e['style']) . '.png';

    $teile = is_array($e['params']) ? $e['params'] : array();
    if ($e['dark'] !== '0') { $teile['dark'] = $e['dark']; }
    if (stats4u_groesse($e['gr']) !== 100) { $teile['gr'] = stats4u_groesse($e['gr']); }
    if ($e['metrik'] === 'uniq') { $teile['m'] = 'uniq'; }
    $cl = stats4u_cl($e);
    if ($cl !== '') { $teile['cl'] = $cl; }
    // rl=1: anzeigen, nicht zaehlen. Fuer jede Vorschau - bis 1.1.0 zaehlte
    // jeder Blick auf die Einstellungsseite als Besuch.
    if ($nurAnzeigen) { $teile['rl'] = '1'; }

    return $teile ? $url . '?' . http_build_query($teile, '', '&', PHP_QUERY_RFC3986) : $url;
}

/**
 * Die Angaben fuer s4u.js - dieselben Attribute, die der Assistent auf
 * stats4u.net in seinen Skript-Code schreibt: Nummer, Entwurf, alles
 * Einstellbare als data-params (Form, Farben, dunkel, Groesse), Zaehlweise,
 * Sprache, data-private/-alias/-screen. Den Verweis entscheidet s4u.js
 * (siehe Kopf der Datei).
 */
function stats4u_skript_daten($e) {
    $p = is_array($e['params']) ? $e['params'] : array();
    if ($e['dark'] !== '0') { $p['dark'] = $e['dark']; }
    if (stats4u_groesse($e['gr']) !== 100) { $p['gr'] = stats4u_groesse($e['gr']); }

    $d = array('data-id' => (string) $e['id'], 'data-style' => (string) $e['style']);
    if ($p) { $d['data-params'] = http_build_query($p, '', '&', PHP_QUERY_RFC3986); }
    if ($e['metrik'] === 'uniq') { $d['data-metric'] = 'unique'; }
    $cl = stats4u_cl($e);
    if ($cl !== '') { $d['data-lang'] = $cl; }
    if (!empty($e['privat'])) { $d['data-private'] = 'true'; }
    if ((string) $e['alias'] !== '') { $d['data-alias'] = (string) $e['alias']; }
    if (!empty($e['schirm'])) { $d['data-screen'] = '1'; }
    return $d;
}

/**
 * Der ganze Code des Zaehlers, so wie ihn der Assistent auf stats4u.net
 * ausgibt - fuer das Feld auf der Einstellungsseite. Ungekuerzt: bis 1.5.0
 * stand dort nur ein Beispiel mit "...", und das sah aus wie der eigene,
 * abgeschnittene Code.
 *
 * data-lang nur bei fester Sprache. "Wie die Seite" setzt das Plugin je Seite
 * selbst ein (stats4u_skript_daten); stuende hier die Sprache der
 * Einstellungsseite, machte ein geaenderter und gespeicherter Code daraus eine
 * feste - auf einer mehrsprachigen Seite spraeche der Zaehler dann ueberall
 * dieselbe Sprache.
 */
function stats4u_code_text($e) {
    if ((string) $e['id'] === '') { return ''; }
    $d = stats4u_skript_daten(array_merge($e, array('sprache' => $e['sprache'] === 'site' ? '' : $e['sprache'])));
    $teile = array('src="' . STATS4U_SKRIPT . '"');
    foreach ($d as $k => $v) { $teile[] = $k . '="' . $v . '"'; }
    return '<script ' . implode(' ', $teile) . ' async></script>';
}

/**
 * Hat jemand den Code im Feld geaendert? Das Feld zeigt den gespeicherten
 * Code; kaeme er unveraendert zurueck und wuerde gelesen, setzte er die
 * Auswahlfelder unter "Aussehen" beim Speichern wieder auf seinen Stand.
 * Leerraum zaehlt nicht - das Feld bricht lange Zeilen nur um.
 */
function stats4u_code_geaendert($code, $vorher) {
    $norm = function ($s) { return trim(preg_replace('/\s+/', ' ', (string) $s)); };
    return $norm($code) !== '' && $norm($code) !== $norm($vorher);
}

/**
 * Was am Platz des Zaehlers steht.
 *
 * Ohne Consent-Werkzeug das offizielle Skript ('skript' => seine Attribute);
 * mit einem ein leerer Platzhalter ('platzhalter' => die Angaben), in den der
 * Einzeiler aus stats4u_aktivierer() das Skript nach der Einwilligung setzt.
 * Die eine Entscheidung fuer beide Wege: stats4u_html() gibt HTML zurueck,
 * stats4u_kasten_ausgeben() gibt es aus.
 */
function stats4u_zaehler_teile($e) {
    $daten = stats4u_skript_daten($e);
    if (stats4u_cmp($e) === null) {
        return array('skript' => array('src' => STATS4U_SKRIPT, 'async' => true) + $daten);
    }
    stats4u_wartet(true);
    return array('platzhalter' => $daten);
}

/**
 * Das fertige Stueck HTML als Zeichenkette - fuer Kurzcode, Block, the_content
 * und den Puffer des Seitenfusses, die HTML zurueckgeben statt auszugeben.
 * Gebaut mit wp_get_script_tag() (maskiert jedes Attribut) und esc_attr().
 *
 * Die Vorschau (nur das Bild, rl=1) baut seit 1.5.0 die Einstellungsseite
 * selbst; der Zweig dafuer hier wurde nie mehr aufgerufen und ist weg.
 */
function stats4u_html() {
    $e = stats4u_einstellungen();
    if ($e['id'] === '') { return ''; }
    $t = stats4u_zaehler_teile($e);
    if (isset($t['skript'])) {
        return '<span class="stats4u-zaehler">' . trim(wp_get_script_tag($t['skript'])) . '</span>';
    }
    return '<span class="stats4u-zaehler" data-stats4u="' . esc_attr(wp_json_encode($t['platzhalter'])) . '"></span>';
}

/** Der Zaehler in seinem Kasten, als Zeichenkette (siehe stats4u_html()). */
function stats4u_kasten($klasse, $stil) {
    $html = stats4u_html();
    if ($html === '') { return ''; }
    return '<div class="' . esc_attr($klasse) . '" style="' . esc_attr($stil) . '">' . $html . '</div>';
}

/**
 * Derselbe Kasten, direkt ausgegeben - fuer die Plaetze, die in wp_footer
 * schreiben. Jeder Wert wird erst hier, beim Ausgeben, maskiert:
 * wp_print_script_tag() maskiert die Attribute des Skripts selbst.
 */
function stats4u_kasten_ausgeben($klasse, $stil) {
    $e = stats4u_einstellungen();
    if ($e['id'] === '') { return; }
    $t = stats4u_zaehler_teile($e);
    echo '<div class="' . esc_attr($klasse) . '" style="' . esc_attr($stil) . '">';
    if (isset($t['skript'])) {
        echo '<span class="stats4u-zaehler">';
        wp_print_script_tag($t['skript']);
        echo '</span>';
    } else {
        echo '<span class="stats4u-zaehler" data-stats4u="' . esc_attr(wp_json_encode($t['platzhalter'])) . '"></span>';
    }
    echo '</div>';
}

/**
 * Unsichtbar, bis s4u.js den Zaehler gezeichnet hat.
 *
 * Bis dahin (und ohne Einwilligung fuer immer) steht im Kasten nur ein Skript
 * oder ein leerer Platzhalter - aber sein Rand bliebe als Luecke stehen. Mit
 * :has() faellt der Kasten weg, bis ein Bild darin ist; ein Browser ohne
 * :has() verwirft die Regel und zeigt die Luecke.
 */
add_action('wp_enqueue_scripts', 'stats4u_stil');
function stats4u_stil() {
    $e = stats4u_einstellungen();
    if ($e['id'] === '') { return; }
    wp_register_style('stats4u', false, array(), STATS4U_VERSION);
    wp_enqueue_style('stats4u');
    wp_add_inline_style('stats4u', ':is(.stats4u-fuss,.stats4u-ecke,.wp-block-stats4u-counter):not(:has(img)){display:none}');
}

function stats4u_ausrichtung($e) {
    return in_array($e['ausrichtung'], array('left', 'center', 'right'), true) ? $e['ausrichtung'] : 'center';
}

/**
 * Der Einzeiler fuer Werkzeuge, die nur Skripte freischalten, und fuer die
 * WP Consent API. Einmal je Seite, am Ende von wp_footer - nach allen
 * Zaehlern, auch denen aus Kurzcode und Block.
 */
add_action('wp_footer', 'stats4u_aktivierer', 100);
function stats4u_aktivierer() {
    if (!stats4u_wartet()) { return; }
    $e   = stats4u_einstellungen();
    $cmp = stats4u_cmp($e);
    if (!$cmp) { return; }

    $wert = stats4u_consent_wert($e, $cmp);
    // Ohne die Kennung, die das Werkzeug je Seite vergibt, bleibt der Zaehler
    // gesperrt - lieber kein Zaehler als einer ohne Einwilligung.
    if ($wert === '' && $cmp['art'] === 'pflicht') { return; }

    // an(): in jeden Platzhalter das offizielle s4u.js mit seinen Angaben.
    // Danach steht es als window.stats4uAn bereit - fuer Seiten, die ohne
    // Neuaufbau wechseln und dabei neue Platzhalter einsetzen. Erst nach der
    // Einwilligung: vorher gibt es die Funktion dort nicht.
    // Werte kommen als JSON mit JSON_HEX_TAG/-AMP ins Skript: in ihnen kann
    // kein <, > oder & stehen - also auch kein </script> und kein <!--.
    $an = "function an(){window.stats4uAn=an;var l=document.querySelectorAll('span[data-stats4u]');for(var i=0;i<l.length;i++){"
        . "var p=l[i],d={};try{d=JSON.parse(p.getAttribute('data-stats4u'))||{};}catch(x){}p.removeAttribute('data-stats4u');"
        . "var s=document.createElement('script');for(var k in d){if(/^data-[a-z]+$/.test(k)){s.setAttribute(k,String(d[k]));}}"
        . 's.src=' . wp_json_encode(STATS4U_SKRIPT, JSON_HEX_TAG | JSON_HEX_AMP) . ";s.async=true;p.appendChild(s);}}";
    $los = "if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',los);}else{los();}";

    if ($cmp['weg'] === 'api') {
        $js = '(function(k){' . $an . 'function los(){' . stats4u_api_js($e['consent']) . '}' . $los . '})('
            . wp_json_encode($wert, JSON_HEX_TAG | JSON_HEX_AMP) . ');';
        wp_print_inline_script_tag($js, array('id' => 'stats4u-consent'));
        return;
    }
    $freigabe = add_query_arg('ver', STATS4U_VERSION, plugins_url('freigabe.js', __FILE__));
    $attr = array();
    foreach ($cmp['attr'] as $k => $v) { $attr[$k] = str_replace(array('{wert}', '{freigabe}'), array($wert, $freigabe), $v); }
    $attr['id'] = 'stats4u-consent';
    if ($cmp['weg'] === 'extern') {
        // Cookie Information und Civic wollen die Adresse in ihrem eigenen
        // Attribut ({freigabe}); die uebrigen in src.
        $eigenes = false;
        foreach ($cmp['attr'] as $v) { if (strpos($v, '{freigabe}') !== false) { $eigenes = true; } }
        if (!$eigenes) { $attr['src'] = $freigabe; }
        wp_print_script_tag($attr);
        return;
    }
    if ($cmp['weg'] === 'skript') {
        wp_print_inline_script_tag('(function(){' . $an . 'function los(){an();}' . $los . '})();', $attr);
    }
}

// Die WP Consent API will wissen, welche Plugins sie befragen.
add_filter('wp_consent_api_registered_' . plugin_basename(__FILE__), '__return_true');

/**
 * Ein Satz mit einem Verweis darin. $satz kommt schon durch esc_html__(), der
 * Verweis wird hier mit esc_url()/esc_html() gebaut; ausgegeben wird das
 * Ganze erst durch wp_kses() mit stats4u_erlaubt_link().
 */
function stats4u_satz_mit_link($satz, $url, $text) {
    $link = sprintf('<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url($url), esc_html($text));
    return sprintf($satz, $link);
}

function stats4u_erlaubt_link() {
    return array('a' => array('href' => true, 'target' => true, 'rel' => true));
}

/**
 * Was die kleinen Bilder der Einstellungsseite enthalten duerfen - fuer
 * wp_kses() beim Ausgeben (stats4u_platz_bild, stats4u_menue_bild).
 * Attributnamen klein: wp_kses vergleicht UND schreibt sie so ("viewbox").
 * Im HTML-Dokument macht der Parser daraus im SVG wieder viewBox - gemessen
 * am 26.09.2026 in Edge: viewBox.baseVal 0 0 120 80, dieselbe Groesse wie mit
 * "viewBox" geschrieben.
 */
function stats4u_svg_erlaubt() {
    $form = array('class' => true, 'x' => true, 'y' => true, 'width' => true, 'height' => true,
                  'rx' => true, 'cx' => true, 'cy' => true, 'r' => true, 'd' => true);
    return array(
        'svg'    => array('class' => true, 'viewbox' => true, 'aria-hidden' => true, 'focusable' => true),
        'rect'   => $form,
        'circle' => $form,
        'path'   => $form,
    );
}

// Keine eigene Uebersetzung mehr laden (bis 1.5.0 stats4u_sprache mit den
// mitgelieferten Dateien): WordPress laedt die Sprachpakete von
// translate.wordpress.org seit 4.6 von selbst, sobald die Textdomain
// "stats4u" zum ersten Mal gebraucht wird.

// --- Kurzcode und Block ---------------------------------------------------------
add_shortcode('stats4u', 'stats4u_kurzcode');
function stats4u_kurzcode() {
    // Gebaut mit wp_get_script_tag() und esc_attr() - siehe stats4u_html().
    return stats4u_html();
}

/**
 * Der Block "Stats4U counter". Ohne Build-Schritt: editor.js ist einfaches
 * JavaScript mit wp.element.createElement. Im Editor zeigt er das
 * Vorschaubild (rl=1, zaehlt nicht), auf der Seite rendert ihn PHP - mit
 * derselben Consent-Behandlung wie ueberall.
 */
add_action('init', 'stats4u_block');
function stats4u_block() {
    if (!function_exists('register_block_type')) { return; }
    wp_register_script('stats4u-editor', plugins_url('editor.js', __FILE__),
                       array('wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components'), STATS4U_VERSION, true);
    $e = stats4u_einstellungen();
    wp_add_inline_script('stats4u-editor', 'window.stats4uEditor=' . wp_json_encode(array(
        'titel'         => __('Stats4U counter', 'stats4u'),
        'beschreibung'  => __('Your visitor counter from stats4u.net.', 'stats4u'),
        'vorschau'      => $e['id'] !== '' ? stats4u_bildadresse($e, true) : '',
        'leer'          => __('Set up your counter first under Settings > Stats4U.', 'stats4u'),
        'alt'           => __('Preview of the Stats4U counter', 'stats4u'),
        'nichtGezaehlt' => __('Preview - not counted.', 'stats4u'),
        'keineVorschau' => __('The preview image could not be loaded from stats4u.net. The counter on your site is not affected.', 'stats4u'),
        // Der Weg zu den Einstellungen nur fuer, wer sie oeffnen darf.
        'einstellungen' => current_user_can('manage_options') ? admin_url('options-general.php?page=stats4u') : '',
        'einrichten'    => __('Set up the counter', 'stats4u'),
    ), JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');
    register_block_type('stats4u/counter', array(
        'api_version'     => 3,
        'editor_script'   => 'stats4u-editor',
        'render_callback' => 'stats4u_block_ausgabe',
        'attributes'      => array('ausrichtung' => array('type' => 'string', 'default' => 'center')),
        'supports'        => array('html' => false),
    ));
}

function stats4u_block_ausgabe($attr) {
    $a = (isset($attr['ausrichtung']) && in_array($attr['ausrichtung'], array('left', 'center', 'right'), true))
       ? $attr['ausrichtung'] : 'center';
    return stats4u_kasten('wp-block-stats4u-counter', 'text-align:' . $a);
}

// --- Automatische Plaetze --------------------------------------------------------
//
// unter  - direkt hinter dem Fussbereich des Themes (Vorgabe)
// im     - im Fussbereich, an seinem Ende
// ende   - vor </body>, wie bis 1.3.0
// inhalt - unter dem Inhalt von Beitraegen und Seiten
// ecke_r / ecke_l - fest unten in einer Ecke
// aus    - nur Block und Kurzcode
//
// BIS 1.3.0 hing der Zaehler an wp_footer, also direkt vor </body>. Auf
// lukaswojcik.com (body { display: flex; align-items: center }) wurde er zur
// Spalte NEBEN der Seite, auf halber Hoehe: x = 1124, y = 3456 von 6937 px.

function stats4u_auto_aktiv() {
    static $aktiv = null;
    if ($aktiv === null) {
        $e = stats4u_einstellungen();
        $aktiv = $e['id'] !== '' && $e['platz'] !== 'aus'
              && !is_admin() && !is_feed() && !is_embed() && !wp_doing_ajax()
              && !(defined('REST_REQUEST') && REST_REQUEST);
        if ($aktiv && $e['wo'] === 'start')    { $aktiv = is_front_page(); }
        if ($aktiv && $e['wo'] === 'einzeln')  { $aktiv = is_singular(); }
    }
    return $aktiv;
}

function stats4u_platz() {
    $e = stats4u_einstellungen();
    return stats4u_auto_aktiv() ? $e['platz'] : 'aus';
}

// Unter dem Inhalt: einmal, nur im Hauptinhalt eines einzelnen Beitrags.
add_filter('the_content', 'stats4u_nach_inhalt', 20);
function stats4u_nach_inhalt($inhalt) {
    static $fertig = false;
    if ($fertig || stats4u_platz() !== 'inhalt' || !is_singular() || !in_the_loop() || !is_main_query()) {
        return $inhalt;
    }
    $fertig = true;
    return $inhalt . stats4u_kasten('stats4u-fuss', 'clear:both;text-align:' . stats4u_ausrichtung(stats4u_einstellungen()) . ';margin:1em 0');
}

// Puffer fuer 'unter' und 'im': ab dem Ende von wp_head (das ruft jedes
// Theme; wp_body_open fehlt z. B. auf lukaswojcik.com). Vorrang PHP_INT_MAX:
// als letzter in wp_head, damit Puffer anderer Plugins UNTER dem eigenen liegen.
add_action('wp_head', 'stats4u_puffer_start', PHP_INT_MAX);

// Vorrang 0: Elementor Pro gibt seinen Fussbereich IN einem get_footer-Handler
// aus und ruft dort auch wp_footer() - so liegt das schon im Puffer.
add_action('get_footer', 'stats4u_puffer_fuss', 0);
function stats4u_puffer_fuss() {
    global $stats4u_puffer;
    stats4u_puffer_start();
    // Merken, wo im Puffer der Fussbereich des Themes beginnt.
    if (!empty($stats4u_puffer) && $stats4u_puffer['fuss'] === null
        && ob_get_level() === $stats4u_puffer['stufe']) {
        $stats4u_puffer['fuss'] = (int) ob_get_length();
    }
}

function stats4u_puffer_start() {
    global $stats4u_puffer;
    if (!empty($stats4u_puffer) || did_action('wp_footer') || !in_array(stats4u_platz(), array('unter', 'im'), true)) { return; }
    // Mit Rueckruf: stats4u_puffer_zurueck() gibt PHP die Seite zurueck, das
    // Plugin selbst gibt sie nicht aus (bis 1.5.0: ob_get_clean() und echo).
    ob_start('stats4u_puffer_zurueck');
    $stats4u_puffer = array('stufe' => ob_get_level(), 'fuss' => null, 'zaehler' => '', 'platz' => '');
}

/**
 * Der Rueckruf des Puffers. PHP reicht ihm die gepufferte Seite und schickt
 * weiter, was er zurueckgibt - so kommt der Zaehler hinter (oder in) den
 * Seitenfuss, ohne dass das Plugin fremdes HTML ausgibt.
 *
 * Scharf nur, wenn stats4u_fuss() den Puffer am Ende von wp_footer schliesst
 * und den Zaehler hinterlegt hat. Leert ihn jemand anders (ein anderes Plugin,
 * das Ende der Anfrage, ob_flush zwischendurch), kommt die Seite unveraendert
 * zurueck. Ausgeben darf ein solcher Rueckruf nichts - deshalb baut
 * stats4u_fuss() den Zaehler vorher.
 */
function stats4u_puffer_zurueck($html) {
    global $stats4u_puffer;
    if (empty($stats4u_puffer['zaehler'])) { return $html; }
    $zaehler = $stats4u_puffer['zaehler'];
    $stats4u_puffer['zaehler'] = '';
    $spanne = stats4u_fuss_spanne($html, $stats4u_puffer['fuss']);
    if ($spanne === null) {
        // Kein Seitenfuss zu erkennen: ans Ende, wie 'ende'.
        return $html . $zaehler;
    }
    $stelle = ($stats4u_puffer['platz'] === 'im') ? $spanne[1] : $spanne[2];
    return substr($html, 0, $stelle) . $zaehler . substr($html, $stelle);
}

/**
 * Weist sich ein oeffnendes Tag als Seitenfuss aus? Namen als ganze Woerter:
 * "entry-footer" ist nicht "footer". wp-block-template-part nur an <footer> -
 * an einem <div> ist es irgendein Vorlagenteil.
 */
function stats4u_ist_seitenfuss($name, $tag) {
    if (preg_match('/(?<![\w-])role\s*=\s*["\']?contentinfo\b/i', $tag)) { return true; }
    if (preg_match('/(?<![\w-])itemtype\s*=\s*["\']?[^"\'>]*WPFooter/i', $tag)) { return true; }
    $namen = array('colophon', 'footer', 'site-footer', 'main-footer', 'page-footer', 'global-footer',
                   'elementor-location-footer');
    if ($name === 'footer') { $namen[] = 'wp-block-template-part'; }
    foreach (array('id', 'class') as $attr) {
        if (preg_match('/(?<![\w-])' . $attr . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $m)) {
            $wert = strtolower(($m[1] ?? '') . ($m[2] ?? '') . ($m[3] ?? ''));
            if (array_intersect(preg_split('/\s+/', trim($wert)), $namen)) { return true; }
        }
    }
    return false;
}

/**
 * Zum oeffnenden Tag bei $start das passende schliessende suchen - Skripte,
 * Stile und Kommentare uebersprungen, gleichnamige verschachtelte
 * mitgezaehlt. Rueckgabe array(Beginn des schliessenden Tags, Ende) oder null.
 */
function stats4u_schliesst($html, $start, $name) {
    $re = '~<!--.*?-->|<(script|style)\b[^>]*>.*?</\1\s*>|<(/?)' . $name . '(?=[\s>/])[^>]*>~is';
    if (!preg_match_all($re, $html, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, $start)) { return null; }
    $tiefe = 0;
    foreach ($m as $t) {
        if (!isset($t[2]) || $t[2][1] < 0) { continue; }
        $tiefe += ($t[2][0] === '') ? 1 : -1;
        if ($tiefe === 0) { return array($t[0][1], $t[0][1] + strlen($t[0][0])); }
    }
    return null;
}

/**
 * Der Seitenfuss im Puffer: array(Beginn, Beginn des schliessenden Tags,
 * Ende) oder null.
 *
 * Erste Wahl: der letzte AEUSSERSTE Kandidat (footer, div, section, aside),
 * der sich als Seitenfuss ausweist - bei GeneratePress steckt das <footer>
 * in einem <div class="site-footer">, und der Zaehler gehoert unter den
 * ganzen Balken. Sonst das erste <footer> ab get_footer(), aber NUR dort:
 * davor stehen Beitraege mit <footer class="entry-footer">.
 */
function stats4u_fuss_spanne($html, $fuss_ab) {
    $re = '~<!--.*?-->|<(script|style)\b[^>]*>.*?</\1\s*>|<(footer|div|section|aside)(?=[\s>/])[^>]*>~is';
    if (!preg_match_all($re, $html, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) { return null; }
    $kandidaten = array();
    $erstes_ab_fuss = null;
    foreach ($m as $t) {
        if (!isset($t[2]) || $t[2][1] < 0) { continue; }
        $name = strtolower($t[2][0]);
        $beginn = $t[0][1];
        if (stats4u_ist_seitenfuss($name, $t[0][0])) {
            $zu = stats4u_schliesst($html, $beginn, $name);
            if ($zu) { $kandidaten[] = array($beginn, $zu[0], $zu[1]); }
        } elseif ($erstes_ab_fuss === null && $name === 'footer' && $fuss_ab !== null && $beginn >= $fuss_ab) {
            $zu = stats4u_schliesst($html, $beginn, 'footer');
            if ($zu) { $erstes_ab_fuss = array($beginn, $zu[0], $zu[1]); }
        }
    }
    $aussen = null;
    foreach ($kandidaten as $k) {
        foreach ($kandidaten as $o) {
            if ($o !== $k && $o[0] <= $k[0] && $o[2] >= $k[2]) { continue 2; }
        }
        $aussen = $k; // der letzte aeusserste gewinnt
    }
    return $aussen ?: $erstes_ab_fuss;
}

// Vorrang PHP_INT_MIN: den eigenen Puffer schliessen, bevor irgendein anderer
// wp_footer-Handler etwas ausgibt oder einen Puffer anfasst.
add_action('wp_footer', 'stats4u_fuss', PHP_INT_MIN);
function stats4u_fuss() {
    global $stats4u_puffer;
    static $fertig = false;
    $platz = stats4u_platz();
    if ($fertig || !in_array($platz, array('unter', 'im', 'ende'), true)) { return; }
    $fertig = true;

    // clear: hinter gefloateten Fussbereichen; grid-column: in einem Raster
    // ueber die volle Breite statt in die naechste freie Zelle.
    $stil = 'clear:both;grid-column:1/-1;text-align:' . stats4u_ausrichtung(stats4u_einstellungen()) . ';margin:1em 0';

    if (!empty($stats4u_puffer) && $stats4u_puffer['stufe'] > 0
        && ob_get_level() === $stats4u_puffer['stufe']) {
        // Der eigene Puffer liegt obenauf: Zaehler hinterlegen, Puffer
        // schliessen - einsetzen tut ihn stats4u_puffer_zurueck().
        $stats4u_puffer['zaehler'] = stats4u_kasten('stats4u-fuss', $stil);
        $stats4u_puffer['platz']   = $platz;
        $stats4u_puffer['stufe']   = -1;
        ob_end_flush();
        return;
    }
    // 'ende', oder ein fremder Puffer liegt ueber dem eigenen: hier, am Ende.
    stats4u_kasten_ausgeben('stats4u-fuss', $stil);
}

// Fest in einer Ecke: ueber allem, unabhaengig vom Theme.
add_action('wp_footer', 'stats4u_ecke', 10);
function stats4u_ecke() {
    $platz = stats4u_platz();
    if ($platz !== 'ecke_r' && $platz !== 'ecke_l') { return; }
    $seite = ($platz === 'ecke_l') ? 'left' : 'right';
    stats4u_kasten_ausgeben('stats4u-ecke', 'position:fixed;bottom:12px;' . $seite . ':12px;z-index:99990;line-height:0');
}

// --- Einstellungsseite -------------------------------------------------------------
add_action('admin_menu', 'stats4u_menue');
function stats4u_menue() {
    // Den Menuetitel gibt WordPress ungefiltert aus (dort darf HTML stehen,
    // etwa eine Zahl in einer Blase) - deshalb maskiert.
    add_options_page(esc_html__('Stats4U', 'stats4u'), esc_html__('Stats4U', 'stats4u'), 'manage_options', 'stats4u', 'stats4u_seite');
}

add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'stats4u_aktionslinks');
function stats4u_aktionslinks($links) {
    array_unshift($links, '<a href="' . esc_url(admin_url('options-general.php?page=stats4u')) . '">'
                        . esc_html__('Settings', 'stats4u') . '</a>');
    return $links;
}

add_action('admin_init', 'stats4u_registrieren');
function stats4u_registrieren() {
    register_setting('stats4u_gruppe', STATS4U_OPTION, array(
        'type'              => 'array',
        'sanitize_callback' => 'stats4u_saeubern',
        'default'           => stats4u_vorgaben(),
    ));
}

/**
 * Alles, was aus dem Formular kommt, wird hier beschnitten - nicht beim
 * Ausgeben.
 *
 * Achtung, WordPress ruft diese Funktion beim ALLERERSTEN Speichern zweimal:
 * einmal mit dem Formular, einmal mit dem eigenen Ergebnis (update_option ->
 * add_option). Deshalb versteht sie beide Formen.
 */
function stats4u_saeubern($ein) {
    $ein = is_array($ein) ? $ein : array();
    $alt = stats4u_einstellungen();
    $v   = stats4u_vorgaben();
    $aus = $alt;

    // Zweiter Durchlauf: schon gesaeuberte Werte - Zaehler direkt uebernehmen.
    if (isset($ein['id']) && !isset($ein['code'])) {
        $aus['id']     = preg_replace('/[^0-9]/', '', (string) $ein['id']);
        $aus['style']  = preg_replace('/[^0-9a-z_]/', '', strtolower((string) ($ein['style'] ?? $v['style']))) ?: $v['style'];
        $aus['params'] = stats4u_params_saeubern($ein['params'] ?? array());
        $aus['privat'] = empty($ein['privat']) ? 0 : 1;
        $aus['alias']  = substr(preg_replace('/[^a-z0-9_-]/', '', strtolower((string) ($ein['alias'] ?? ''))), 0, 40);
        $aus['schirm'] = empty($ein['schirm']) ? 0 : 1;
    }

    // Aussehen, Platz, Consent aus dem Formular.
    $wahl = function ($k, $erlaubt) use ($ein, $alt) {
        $w = isset($ein[$k]) ? (string) $ein[$k] : (string) $alt[$k];
        return in_array($w, $erlaubt, true) ? $w : $erlaubt[0];
    };
    $aus['gr']          = stats4u_groesse($ein['gr'] ?? $alt['gr']);
    $aus['sprache']     = $wahl('sprache', array_merge(array('', 'site'), stats4u_sprachen()));
    $aus['dark']        = $wahl('dark', array('auto', '1', '0'));
    $aus['metrik']      = $wahl('metrik', array('', 'uniq'));
    $aus['platz']       = $wahl('platz', array('unter', 'im', 'ende', 'inhalt', 'ecke_r', 'ecke_l', 'aus'));
    $aus['ausrichtung'] = $wahl('ausrichtung', array('center', 'left', 'right'));
    $aus['wo']          = $wahl('wo', array('alle', 'start', 'einzeln'));
    $aus['consent']     = $wahl('consent', array_merge(array(''), array_keys(stats4u_cmps()), array('eigen')));
    $aus['consent_wert']  = substr(preg_replace('/[^A-Za-z0-9 _.:-]/', '', (string) ($ein['consent_wert'] ?? $alt['consent_wert'])), 0, 60);
    $aus['consent_eigen'] = stats4u_eigene_attribute_text($ein['consent_eigen'] ?? $alt['consent_eigen']);
    if ($aus['consent_eigen'] === 'type="text/plain"') { $aus['consent_eigen'] = ''; }

    // Der eingefuegte Code zuletzt: was er festlegt, gewinnt gegen die
    // Auswahlfelder - er ist das, was der Nutzer gerade bewusst geaendert hat.
    // Nur wenn er sich geaendert hat: das Feld zeigt den gespeicherten Code
    // (stats4u_code_text), code_vorher ist derselbe Code aus dem Formular.
    $code = isset($ein['code']) ? trim((string) $ein['code']) : '';
    if (stats4u_code_geaendert($code, $ein['code_vorher'] ?? '')) {
        $l = stats4u_code_lesen($code);
        if ($l['fehler'] !== '') {
            // settings_errors() gibt die Meldung ungefiltert aus
            // (wp-admin/includes/template.php) - maskiert wird deshalb hier.
            add_settings_error(STATS4U_OPTION, 'stats4u_code', esc_html(stats4u_fehlertext($l['fehler'])), 'error');
        } else {
            $aus = stats4u_mit_code($aus, $l);
        }
    }

    unset($aus['code'], $aus['code_vorher']);
    return $aus;
}

/**
 * Die Einstellungen $e mit einem gelesenen Code $l darin (stats4u_code_lesen()).
 * Beim Speichern und fuer die Anzeige nach der Rueckkehr vom Assistenten -
 * dieselbe Regel an einer Stelle.
 */
function stats4u_mit_code($e, $l) {
    $e['id'] = $l['id'];
    // Nur eine Nummer eingefuegt: Entwurf und Parameter bleiben. Ein ganzer
    // Code ersetzt alles, was er festlegt - auch data-private, -alias und
    // -screen: fehlen sie darin, sind sie aus.
    if ($l['style'] !== '') {
        $e['style']  = $l['style'];
        $e['params'] = $l['params'];
        $e['privat'] = (int) ($l['privat'] ?? 0);
        $e['alias']  = (string) ($l['alias'] ?? '');
        $e['schirm'] = (int) ($l['schirm'] ?? 0);
    }
    foreach (array('dark', 'gr', 'metrik', 'sprache') as $k) {
        if (isset($l[$k])) { $e[$k] = $l[$k]; }
    }
    return $e;
}

/** Wo stats4u.net nach dem Assistenten hin zurueckfuehren soll. */
function stats4u_erstellen_url() {
    $sprache = strtolower(substr(get_user_locale(), 0, 2));
    $pfad = (in_array($sprache, stats4u_sprachen(), true) && $sprache !== 'en') ? '/' . $sprache . '/' : '/';
    return add_query_arg('wpback', rawurlencode(admin_url('options-general.php?page=stats4u')),
                         'https://www.stats4u.net' . $pfad);
}

/** Was der Betreiber im Werkzeug einstellen muss - ein Satz je Art. */
function stats4u_cmp_hinweis($c) {
    if ($c['art'] === 'dienst') {
        return sprintf(
            /* translators: %s: name of the service to create in the consent tool */
            __('Your consent tool decides per service: add a service named "%s" there, in its statistics category - or enter the name you already use.', 'stats4u'),
            $c['wert']
        );
    }
    if ($c['art'] === 'pflicht') {
        return __('Enter the ID your consent tool uses for statistics - its settings show it. Until then the counter does not load.', 'stats4u');
    }
    return sprintf(
        /* translators: %s: name of a consent category, e.g. statistics */
        __('Uses the category "%s" of your consent tool. Change it only if yours is called differently.', 'stats4u'),
        $c['wert']
    );
}

/**
 * Ist das gewaehlte Consent-Werkzeug eines mit WordPress-Plugin, das hier nicht
 * aktiv ist? '' = nein (oder nicht feststellbar), 'nie' = der Zaehler wartet auf
 * eine Freigabe, die so nicht kommt, 'sofort' = das Skript hat eine eigene
 * Adresse und laedt ohne das Werkzeug gleich. Werkzeuge ohne Plugin-Liste
 * werden auch per Skript eingebunden - fuer sie gibt es keinen Hinweis.
 */
function stats4u_cmp_ohne_plugin($e, $erkannte) {
    $cmp = stats4u_cmp($e);
    if (!$cmp || $e['consent'] === 'eigen' || empty($cmp['plugins']) || in_array($e['consent'], $erkannte, true)) {
        return '';
    }
    if ($cmp['weg'] === 'extern') {
        foreach ($cmp['attr'] as $v) {
            if (strpos($v, '{freigabe}') !== false) { return 'nie'; }
        }
        return 'sofort';
    }
    return 'nie';
}

/** Welche Consent-Werkzeuge sind hier als Plugin aktiv? */
function stats4u_cmps_erkannt() {
    if (!function_exists('is_plugin_active')) { require_once ABSPATH . 'wp-admin/includes/plugin.php'; }
    $da = array();
    foreach (stats4u_cmps() as $k => $c) {
        foreach ((array) ($c['plugins'] ?? array()) as $p) {
            if (is_plugin_active($p)) { $da[] = $k; break; }
        }
    }
    return $da;
}

/**
 * Eine Skizze je Platz fuer die Einstellungsseite: Seite, Kopf, Inhalt, Fuss -
 * und wo der Zaehler landet, in der Farbe des Admin-Themas. Fest im Code, keine
 * Eingabe darin.
 */
function stats4u_platz_bild($platz) {
    $pille = function ($x, $y, $klasse = 's4u-z') {
        return '<rect x="' . $x . '" y="' . $y . '" width="22" height="6" rx="3" class="' . $klasse . '"/>';
    };
    $zaehler = array(
        'unter'  => $pille(49, 67),
        'im'     => $pille(84, 55),
        'ende'   => '<path d="M8 69.5h104" class="s4u-strich"/>' . $pille(49, 72),
        'inhalt' => $pille(8, 43),
        'ecke_r' => $pille(92, 71),
        'ecke_l' => $pille(6, 71),
        'aus'    => $pille(49, 43, 's4u-z-frei'),
    );
    return '<svg class="s4u-platz-bild" viewBox="0 0 120 80" aria-hidden="true" focusable="false">'
         . '<rect x="1" y="1" width="118" height="78" rx="5" class="s4u-seite"/>'
         . '<rect x="8" y="7" width="104" height="7" rx="2" class="s4u-grau"/>'
         . '<rect x="8" y="20" width="72" height="4" rx="2" class="s4u-grau"/>'
         . '<rect x="8" y="28" width="96" height="4" rx="2" class="s4u-grau"/>'
         . '<rect x="8" y="36" width="60" height="4" rx="2" class="s4u-grau"/>'
         . '<rect x="8" y="52" width="104" height="12" rx="2" class="s4u-fussleiste"/>'
         . ($zaehler[$platz] ?? '') . '</svg>';
}

// Stil und ein paar Zeilen Skript fuer die Einstellungsseite: Karten statt der
// langen Formulartabelle, Umschalter, Bildkarten fuer den Platz; das Skript
// blendet ein, was zur Wahl passt, und zieht die Vorschau nach. Ohne Skript
// funktioniert die Seite genauso, nur zeigt sie alles und die Vorschau bleibt.
add_action('admin_enqueue_scripts', 'stats4u_admin_skript');
function stats4u_admin_skript($seite) {
    if ($seite !== 'settings_page_stats4u') { return; }
    wp_register_style('stats4u-admin', false, array(), STATS4U_VERSION);
    wp_enqueue_style('stats4u-admin');
    // Farben aus der Palette des Admin-Bereichs; die Akzentfarbe folgt dem
    // Farbschema des Nutzers (--wp-admin-theme-color, seit WordPress 5.7).
    wp_add_inline_style('stats4u-admin', implode('', array(
        '.s4u-admin{max-width:1000px}',
        '.s4u-kopf{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:6px 0 14px}',
        '.s4u-kopf h1{margin:0;padding:9px 0 4px}',
        '.s4u-version{font-size:12px;line-height:1;padding:4px 8px;border-radius:999px;background:#f0f0f1;color:#50575e}',
        '.s4u-karte{background:#fff;border:1px solid #c3c4c7;border-radius:8px;box-shadow:0 1px 2px rgba(0,0,0,.04);margin:0 0 20px}',
        '.s4u-karte>h2{margin:0;padding:14px 20px;font-size:14px;line-height:1.4;border-bottom:1px solid #f0f0f1}',
        '.s4u-karte.s4u-neu{border-color:#00a32a;box-shadow:0 0 0 1px #00a32a}',
        '.s4u-zaehler{display:flex;flex-wrap:wrap;align-items:center;gap:20px 28px;padding:20px}',
        '.s4u-buehne{flex:0 0 auto;display:flex;align-items:center;justify-content:center;min-width:240px;min-height:120px;',
        'padding:24px;box-sizing:border-box;border-radius:8px;background:#f6f7f7;border:1px solid #f0f0f1;transition:background .2s}',
        '.s4u-buehne.s4u-dunkel{background:#1d2327;border-color:#1d2327}',
        '.s4u-buehne img{display:block;max-width:100%;height:auto}',
        '.s4u-zaehler-info{flex:1 1 260px;min-width:0}',
        '.s4u-nr{margin:0 0 2px;font-size:15px;font-weight:600;color:#1d2327}',
        '.s4u-aktionen{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:14px 0 4px}',
        '.s4u-code{margin:0;padding:12px 20px 16px;border-top:1px solid #f0f0f1}',
        '.s4u-code summary{cursor:pointer;font-weight:600;padding:4px 0;color:#2271b1}',
        '.s4u-code textarea{margin-top:8px}',
        // Ein Klick markiert den ganzen Aufruf fuer die Theme-Datei.
        '.s4u-snippet{-webkit-user-select:all;user-select:all;cursor:text}',
        '.s4u-felder{padding:0 20px}',
        '.s4u-feld{display:grid;grid-template-columns:minmax(140px,210px) minmax(0,1fr);gap:6px 24px;align-items:start;padding:16px 0;border-top:1px solid #f0f0f1}',
        '.s4u-feld:first-child{border-top:0}',
        '.s4u-feld[hidden]{display:none}',
        '.s4u-lab{font-weight:600;color:#1d2327;padding-top:6px}',
        '.s4u-feld .description{margin-top:6px}',
        // Eine Auswahl ist so breit wie ihre laengste Zeile ("after consent in
        // another tool - enter its attributes") und ragte auf dem Handy aus der Karte.
        '.s4u-admin select{max-width:100%}',
        // Als Rasterzelle wuerde der Umschalter die ganze Spalte fuellen.
        '.s4u-segment{justify-self:start;display:inline-flex;flex-wrap:wrap;max-width:100%;border:1px solid #8c8f94;border-radius:6px;overflow:hidden;background:#fff}',
        '.s4u-segment label{position:relative;margin:0}',
        '.s4u-segment label+label{border-left:1px solid #8c8f94}',
        '.s4u-segment input{position:absolute;opacity:0;width:1px;height:1px;margin:0;pointer-events:none}',
        '.s4u-segment span{display:block;padding:6px 14px;line-height:1.6;cursor:pointer;color:#1d2327}',
        '.s4u-segment label:hover span{background:#f6f7f7}',
        '.s4u-segment input:checked+span{background:var(--wp-admin-theme-color,#2271b1);color:#fff}',
        '.s4u-segment input:focus-visible+span{outline:2px solid var(--wp-admin-theme-color,#2271b1);outline-offset:-2px;box-shadow:inset 0 0 0 3px #fff}',
        '.s4u-plaetze{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;margin:0 0 8px}',
        '.s4u-platz{display:flex;flex-direction:column;gap:8px;padding:10px;border:1px solid #dcdcde;border-radius:8px;cursor:pointer;background:#fff}',
        '.s4u-platz:hover{border-color:#8c8f94}',
        '.s4u-platz:has(input:checked){border-color:var(--wp-admin-theme-color,#2271b1);box-shadow:0 0 0 1px var(--wp-admin-theme-color,#2271b1)}',
        '.s4u-platz-bild{display:block;width:100%;height:auto}',
        '.s4u-platz-zeile{display:flex;align-items:flex-start;gap:6px;font-size:13px;line-height:1.4}',
        '.s4u-platz-zeile input{flex:none;margin:1px 0 0}',
        '.s4u-platz-bild .s4u-seite{fill:#f6f7f7;stroke:#c3c4c7}',
        '.s4u-platz-bild .s4u-grau{fill:#dcdcde}',
        '.s4u-platz-bild .s4u-fussleiste{fill:#c3c4c7}',
        '.s4u-platz-bild .s4u-z{fill:var(--wp-admin-theme-color,#2271b1)}',
        '.s4u-platz-bild .s4u-z-frei{fill:none;stroke:var(--wp-admin-theme-color,#2271b1);stroke-dasharray:3 2}',
        '.s4u-platz-bild .s4u-strich{fill:none;stroke:#a7aaad;stroke-dasharray:2 2}',
        '.s4u-kopf-knopf{margin-left:auto!important}',
        // .button setzt display:inline-block und schluege sonst [hidden].
        '.s4u-admin [hidden]{display:none!important}',
        '.s4u-unterzeile{margin:-6px 0 14px}',
        // Auswahl beim ersten Aufruf
        '.s4u-start>h2{font-size:18px;margin:4px 0 14px}',
        '.s4u-wahl{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px;max-width:760px}',
        '.s4u-wahl-karte{position:relative;display:flex;flex-direction:column;align-items:flex-start;gap:8px;padding:22px;background:#fff;',
        'border:1px solid #c3c4c7;border-radius:10px;color:#1d2327;text-decoration:none;box-shadow:0 1px 2px rgba(0,0,0,.04);transition:border-color .15s,box-shadow .15s}',
        '.s4u-wahl-karte:hover,.s4u-wahl-karte:focus{color:#1d2327;border-color:var(--wp-admin-theme-color,#2271b1);box-shadow:0 0 0 1px var(--wp-admin-theme-color,#2271b1)}',
        '.s4u-wahl-karte strong{font-size:16px}',
        '.s4u-wahl-text{color:#50575e;flex:1 1 auto}',
        '.s4u-wahl-karte .button{margin-top:6px}',
        '.s4u-marke{position:absolute;top:14px;right:14px;font-size:11px;font-weight:600;padding:3px 8px;border-radius:999px;background:#e7f7ee;color:#006b26}',
        '.s4u-wahl-bild{width:40px;height:40px;fill:none;stroke:var(--wp-admin-theme-color,#2271b1);stroke-width:2.2;stroke-linecap:round}',
        '.s4u-wahl-bild circle{fill:var(--wp-admin-theme-color,#2271b1)}.s4u-wahl-bild .s4u-leer{fill:none}',
        // Rahmen: Menue links (Einstellungen) oder Schrittleiste oben (Assistent)
        '.s4u-ansicht-eigen .s4u-rahmen{display:grid;grid-template-columns:190px minmax(0,1fr);gap:24px;align-items:start}',
        '.s4u-menue{position:sticky;top:46px;display:flex;flex-direction:column;gap:2px;padding:8px;background:#fff;border:1px solid #c3c4c7;border-radius:8px}',
        '.s4u-menue a{display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:6px;color:#1d2327;text-decoration:none;font-weight:500}',
        '.s4u-menue a:hover{background:#f6f7f7;color:var(--wp-admin-theme-color,#2271b1)}',
        '.s4u-menue a:focus{box-shadow:0 0 0 2px var(--wp-admin-theme-color,#2271b1);outline:none}',
        '.s4u-menue a[aria-current]{background:var(--wp-admin-theme-color,#2271b1);color:#fff}',
        '.s4u-menue-bild{flex:0 0 auto;width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}',
        '.s4u-menue-bild .s4u-voll{fill:currentColor;stroke:none}',
        '.s4u-js .s4u-teil:not(.s4u-aktiv){display:none}',
        // Die Ueberschrift bekommt beim Umschalten den Fokus (fuer Vorleser),
        // einen Rahmen braucht sie dafuer nicht - sie ist kein Bedienelement.
        '.s4u-teil>h2:focus{outline:none;box-shadow:none}',
        '#s4u_code{resize:vertical;overflow-wrap:anywhere}',
        '.s4u-schritte{display:flex;flex-wrap:wrap;gap:6px 18px;list-style:none;margin:0 0 16px;padding:12px 16px;background:#fff;border:1px solid #c3c4c7;border-radius:8px}',
        '.s4u-schritte li{display:flex;align-items:center;gap:8px;margin:0;color:#646970}',
        '.s4u-schritt-nr{display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;border-radius:50%;border:2px solid #c3c4c7;font-weight:600;font-size:12px;background:#fff}',
        '.s4u-schritte li.s4u-jetzt{color:#1d2327;font-weight:600}',
        '.s4u-schritte li.s4u-jetzt .s4u-schritt-nr{border-color:var(--wp-admin-theme-color,#2271b1);background:var(--wp-admin-theme-color,#2271b1);color:#fff}',
        '.s4u-schritte li.s4u-erledigt{cursor:pointer;color:#1d2327}',
        '.s4u-schritte li.s4u-erledigt .s4u-schritt-nr{border-color:#00a32a;color:#00a32a}',
        '.s4u-ansicht-assistent .s4u-rahmen{max-width:900px}',
        // Knopfleiste: klebt unten, solange das Formular im Bild ist
        '.s4u-leiste{position:sticky;bottom:0;z-index:2;display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:0 0 20px;padding:12px 16px;',
        'background:rgba(255,255,255,.96);border:1px solid #c3c4c7;border-radius:8px;box-shadow:0 -2px 10px rgba(0,0,0,.05)}',
        '.s4u-leiste[hidden]{display:none}',
        '.s4u-leiste .s4u-weiter,.s4u-leiste #s4u_fertig{margin-left:auto}',
        '.s4u-schritt-text{color:#646970}',
        '.s4u-rahmen:not(.s4u-js) .s4u-zurueck,.s4u-rahmen:not(.s4u-js) .s4u-weiter{display:none}',
        '.s4u-zusammen{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:8px 18px;margin:0;flex:1 1 260px}',
        '.s4u-zusammen dt{font-weight:600;color:#1d2327}.s4u-zusammen dd{margin:0}',
        '.s4u-karte-fuss{margin:0;padding:0 20px 18px}',
        '.s4u-status{margin:8px 0 0;font-weight:600}.s4u-status:empty{display:none}',
        '.s4u-ok{color:#008a20}.s4u-fehler{color:#d63638}',
        '.s4u-fb-einleitung{margin:0;padding:14px 20px 0}',
        '.s4u-fb-haken{display:flex;gap:8px;align-items:flex-start;padding-top:4px}',
        '.s4u-fb-haken input{flex:none;margin-top:3px}',
        '.s4u-fb-senden{display:flex;flex-wrap:wrap;align-items:center;gap:8px 14px;padding:4px 20px 0}',
        '#s4u_fb_status{font-weight:600}',
        '#s4u_fb_status.s4u-ok{color:#008a20}',
        '#s4u_fb_status.s4u-fehler{color:#d63638}',
        '.s4u-fb-hinweis{margin:0;padding:10px 20px 18px}',
        // 1.8.0: Ueberblick, Kopierknoepfe, Ladeanzeige, Vorschau ohne Bild, Rueckfrage.
        '.s4u-ueberblick{display:flex;flex-wrap:wrap;gap:6px;margin:10px 0 0;padding:0;list-style:none}',
        '.s4u-ueberblick li{display:inline-flex;align-items:center;gap:4px;margin:0;padding:3px 10px 3px 7px;border-radius:999px;background:#f0f0f1;color:#3c434a;font-size:12px;line-height:1.5}',
        '.s4u-ueberblick li.s4u-achtung{background:#fcf9e8;color:#7a5600}',
        '.s4u-ueberblick .dashicons{width:16px;height:16px;font-size:16px}',
        '.s4u-ueberblick b{font-weight:600}',
        '.s4u-ohne-vorschau{margin:0;max-width:260px;color:#50575e;text-align:center;font-size:13px}',
        '.s4u-buehne.s4u-dunkel .s4u-ohne-vorschau{color:#dcdcde}',
        '.s4u-ohne-vorschau::before{content:"\f128";display:block;margin:0 auto 6px;font:normal 28px/1 dashicons;color:#8c8f94}',
        '.s4u-kopieren{display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin:8px 0 0}',
        '.s4u-kopieren .button{display:inline-flex;align-items:center;gap:4px}',
        '.s4u-kopieren .button .dashicons{width:16px;height:16px;font-size:16px;line-height:1;margin:0 0 0 -2px}',
        '.s4u-kopiert{border-color:#00a32a!important;color:#00691b!important}',
        '.s4u-laedt{position:relative;padding-left:30px!important}',
        '.s4u-laedt::before{content:"";position:absolute;left:9px;top:50%;width:12px;height:12px;margin-top:-8px;border:2px solid currentColor;border-right-color:transparent;border-radius:50%;animation:s4u-dreh .8s linear infinite}',
        '@keyframes s4u-dreh{to{transform:rotate(360deg)}}',
        '@media (prefers-reduced-motion:reduce){.s4u-laedt::before{animation:none}}',
        '.s4u-fb-zaehler{margin:6px 0 0;color:#646970;font-size:12px}.s4u-fb-zaehler.s4u-knapp{color:#7a5600;font-weight:600}',
        '.s4u-menue a .s4u-punkt{margin-left:auto;width:8px;height:8px;border-radius:50%;background:#dba617;box-shadow:0 0 0 2px #fff}',
        '.s4u-menue a[aria-current] .s4u-punkt{box-shadow:0 0 0 2px var(--wp-admin-theme-color,#2271b1)}',
        '.s4u-dialog[hidden]{display:none!important}',
        '.s4u-dialog{position:fixed;inset:0;z-index:100050;display:flex;align-items:center;justify-content:center;padding:16px}',
        '.s4u-dialog-grund{position:absolute;inset:0;background:rgba(0,0,0,.45)}',
        '.s4u-dialog-box{position:relative;width:100%;max-width:460px;padding:20px 22px 18px;box-sizing:border-box;border-radius:8px;background:#fff;box-shadow:0 10px 40px rgba(0,0,0,.25)}',
        '.s4u-dialog-box .dashicons-warning{width:28px;height:28px;font-size:28px;color:#dba617}',
        '.s4u-dialog-text{margin:8px 0 18px;font-size:14px}',
        '.s4u-dialog-knoepfe{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px}',
        // 1.9.0: Pfeil der Auswahlfelder nicht mehr direkt am Text ("100 %v").
        '.wp-core-ui .s4u-admin select{padding-right:36px;min-width:6.5em}',
        // 1.9.0: Platzvorschau - der Zaehler gleitet an den gewaehlten Platz.
        '.s4u-pv{position:relative;height:200px;max-width:420px;border:1px solid #c3c4c7;border-radius:8px;background:#fff;overflow:hidden;box-shadow:0 1px 2px rgba(0,0,0,.04)}',
        '.s4u-pv>span{position:absolute;display:block}',
        '.s4u-pv-leiste{left:0;right:0;top:0;height:16px;background:#f0f0f1;border-bottom:1px solid #dcdcde}',
        '.s4u-pv-leiste i{display:inline-block;width:6px;height:6px;margin:5px 0 0 6px;border-radius:50%;background:#c3c4c7}',
        '.s4u-pv-kopf{left:14px;right:14px;top:26px;height:10px;border-radius:3px;background:#dcdcde}',
        '.s4u-pv-text{left:14px;right:30%;top:46px}',
        '.s4u-pv-text i{display:block;height:5px;margin:0 0 6px;border-radius:3px;background:#e4e4e7}.s4u-pv-text i:nth-child(2){width:85%}.s4u-pv-text i:nth-child(3){width:60%}',
        '.s4u-pv-fuss{left:0;right:0;top:110px;height:44px;background:#dcdcde;transition:box-shadow .3s}',
        '.s4u-pv-fuss i{display:block;width:30%;height:5px;margin:10px 0 0 14px;border-radius:3px;background:#c3c4c7}.s4u-pv-fuss i+i{width:20%;margin-top:6px}',
        '.s4u-pv-linie{left:8px;right:8px;top:177px;border-top:1px dashed #a7aaad}',
        '.s4u-pv-selbst{left:14px;top:76px;padding:1px 8px;border:1px dashed var(--wp-admin-theme-color,#2271b1);border-radius:4px;font:11px/1.6 Consolas,Monaco,monospace;color:var(--wp-admin-theme-color,#2271b1);opacity:0;transition:opacity .3s}',
        '.s4u-pv-zaehler{top:158px;left:50%;transform:translateX(-50%);display:flex!important;align-items:center;gap:4px;padding:1px 8px;border-radius:999px;background:#fff;border:1px solid var(--wp-admin-theme-color,#2271b1);',
        'font-size:10px;font-weight:600;line-height:1.5;color:#1d2327;white-space:nowrap;box-shadow:0 1px 3px rgba(0,0,0,.15);',
        'transition:top .45s cubic-bezier(.2,.8,.2,1),left .45s cubic-bezier(.2,.8,.2,1),transform .45s cubic-bezier(.2,.8,.2,1),opacity .3s,box-shadow .3s}',
        '.s4u-pv-zaehler b{width:6px;height:6px;border-radius:50%;background:var(--wp-admin-theme-color,#2271b1)}',
        '.s4u-pv[data-ausrichtung=left] .s4u-pv-zaehler{left:14px;transform:none}',
        '.s4u-pv[data-ausrichtung=right] .s4u-pv-zaehler{left:calc(100% - 14px);transform:translateX(-100%)}',
        '.s4u-pv[data-platz=im] .s4u-pv-zaehler{top:132px}',
        '.s4u-pv[data-platz=im] .s4u-pv-fuss{box-shadow:inset 0 0 0 2px var(--wp-admin-theme-color,#2271b1)}',
        '.s4u-pv[data-platz=ende] .s4u-pv-zaehler{top:182px}',
        '.s4u-pv[data-platz=inhalt] .s4u-pv-zaehler{top:78px}',
        '.s4u-pv[data-platz^=ecke] .s4u-pv-zaehler{top:176px;box-shadow:0 3px 10px rgba(0,0,0,.25)}',
        '.s4u-pv[data-platz=ecke_r] .s4u-pv-zaehler{left:calc(100% - 10px);transform:translateX(-100%)}',
        '.s4u-pv[data-platz=ecke_l] .s4u-pv-zaehler{left:10px;transform:none}',
        '.s4u-pv[data-platz=aus] .s4u-pv-zaehler{opacity:0}.s4u-pv[data-platz=aus] .s4u-pv-selbst{opacity:1}',
        '.s4u-pv-arten{display:flex;flex-wrap:wrap;gap:6px;margin:10px 0 2px;padding:0;list-style:none}',
        '.s4u-pv-arten li{display:inline-flex;align-items:center;gap:2px;margin:0;padding:2px 10px 2px 5px;border-radius:999px;font-size:12px;line-height:1.5;transition:background .3s,color .3s}',
        '.s4u-pv-arten .dashicons{width:16px;height:16px;font-size:16px}',
        '.s4u-pv-arten .s4u-an{background:#edfaef;color:#00691b}.s4u-pv-arten .s4u-aus{background:#f0f0f1;color:#50575e}',
        // 1.9.0: Ablauf beim Besuch (Consent).
        '.s4u-fluss-zeile{grid-template-columns:minmax(0,1fr)}',
        '.s4u-cf{display:flex;flex-wrap:wrap;align-items:center;gap:10px 30px;margin:4px 0 0;padding:0;list-style:none}',
        '.s4u-cf>li{position:relative;margin:0}',
        '.s4u-cf>li+li::before{content:"\f344";position:absolute;left:-25px;top:50%;margin-top:-10px;font:normal 20px/1 dashicons;color:#8c8f94}',
        '.s4u-cf-schritt{display:flex;align-items:center;gap:6px;padding:8px 12px;border:1px solid #dcdcde;border-radius:8px;background:#f6f7f7;font-size:13px;line-height:1.4}',
        '.s4u-cf-schritt .dashicons{color:var(--wp-admin-theme-color,#2271b1)}',
        '.s4u-cf-ende{display:flex;flex-direction:column;gap:6px;flex:1 1 100%;min-width:0;margin-top:16px!important}',
        // Die Ergebnisse stehen unter den Schritten: Pfeil nach unten statt nach rechts.
        '@media (min-width:783px){.s4u-cf>li.s4u-cf-ende::before{content:none}',
        '.s4u-cf[data-art=sofort]>li:first-child::after,.s4u-cf:not([data-art=sofort])>li.s4u-cf-banner::after{content:"\f347";position:absolute;left:14px;top:100%;margin-top:4px;font:normal 20px/1 dashicons;color:#8c8f94}}',
        '.s4u-cf-weg{display:flex;align-items:flex-start;gap:6px;padding:6px 10px;border-radius:8px;font-size:13px;line-height:1.45}',
        '.s4u-cf-wenn{font-weight:600}',
        '.s4u-cf-ja{background:#edfaef;color:#00521a}.s4u-cf-ja .dashicons{color:#00a32a}',
        '.s4u-cf-nein{background:#f0f0f1;color:#3c434a}.s4u-cf-nein .dashicons{color:#787c82}',
        '.s4u-cf-stopp{background:#fcf0f1;color:#8a2424}.s4u-cf-stopp .dashicons{color:#d63638}',
        '.s4u-cf[data-art=sofort] .s4u-cf-banner,.s4u-cf[data-art=sofort] .s4u-cf-nein,.s4u-cf[data-art=sofort] .s4u-cf-wenn,',
        '.s4u-cf:not([data-art=fehlt]) .s4u-cf-stopp,.s4u-cf[data-art=fehlt] .s4u-cf-ja,.s4u-cf[data-art=fehlt] .s4u-cf-nein{display:none}',
        '.s4u-cf.s4u-cf-neu .s4u-cf-ende,.s4u-cf.s4u-cf-neu .s4u-cf-banner{animation:s4u-auf .4s ease-out}',
        '@keyframes s4u-auf{from{opacity:0;transform:translateY(4px)}to{opacity:1;transform:none}}',
        // 1.9.0: ungespeicherte Aenderungen und der Haken nach dem Speichern.
        '.s4u-menue a .s4u-geaendert{margin-left:auto;width:8px;height:8px;border-radius:50%;background:#dba617;box-shadow:0 0 0 2px #fff}',
        '.s4u-menue a[aria-current] .s4u-geaendert{box-shadow:0 0 0 2px var(--wp-admin-theme-color,#2271b1)}',
        '.s4u-menue a .s4u-punkt+.s4u-geaendert,.s4u-menue a .s4u-geaendert+.s4u-punkt{margin-left:4px}',
        '.s4u-offen{display:inline-flex;align-items:center;gap:6px;color:#7a5600;font-weight:600}.s4u-offen:empty{display:none}',
        '.s4u-offen::before{content:"";width:8px;height:8px;border-radius:50%;background:#dba617}',
        '.s4u-offen.s4u-neutral{color:#3c434a}.s4u-offen.s4u-neutral::before{background:#00a32a}',
        '.s4u-leiste .s4u-verwerfen{margin-left:auto}',
        '.s4u-gespeichert{display:inline-flex;align-items:center;gap:6px;color:#00691b;font-weight:600}',
        '.s4u-gespeichert svg{width:20px;height:20px;fill:none;stroke:#00a32a;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}',
        '.s4u-gespeichert circle{stroke-dasharray:63;stroke-dashoffset:63;animation:s4u-zieh .6s ease-out forwards}',
        '.s4u-gespeichert path{stroke-dasharray:16;stroke-dashoffset:16;animation:s4u-zieh .35s .45s ease-out forwards}',
        '@keyframes s4u-zieh{to{stroke-dashoffset:0}}',
        '@media (prefers-reduced-motion:reduce){.s4u-pv *,.s4u-pv-arten li{transition:none!important}.s4u-cf.s4u-cf-neu *{animation:none!important}',
        '.s4u-gespeichert circle,.s4u-gespeichert path{animation:none;stroke-dashoffset:0}}',
        '@media (max-width:782px){.s4u-feld{grid-template-columns:minmax(0,1fr)}.s4u-lab{padding-top:0}.s4u-lab:empty{display:none}',
        '.s4u-cf{flex-direction:column;align-items:stretch;gap:26px}.s4u-cf>li+li::before{content:"\f347";left:50%;top:-23px;margin:0 0 0 -10px}.s4u-cf-ende{flex-basis:auto;margin-top:0!important}',
        '.s4u-ansicht-eigen .s4u-rahmen{grid-template-columns:minmax(0,1fr);gap:14px}',
        // Auf dem Handy liegt das Menue oben und bricht um - keine Leiste, die seitlich schiebt.
        '.s4u-menue{position:static;flex-direction:row;flex-wrap:wrap}.s4u-menue a{padding:8px 10px}',
        '.s4u-schritte li:not(.s4u-jetzt) .s4u-schritt-name{display:none}',
        '.s4u-buehne{min-width:0;width:100%}',
        '.s4u-segment-stapel{display:flex;flex-direction:column;justify-self:stretch}.s4u-segment-stapel label+label{border-left:0;border-top:1px solid #8c8f94}}',
    )));
    // Das Skript der Seite steht lesbar in admin.js; hier kommen nur seine
    // Daten dazu, als JSON mit JSON_HEX_TAG/-AMP (siehe stats4u_aktivierer):
    // kein <, > oder & in den Werten.
    wp_register_script('stats4u-admin', plugins_url('admin.js', __FILE__), array(), STATS4U_VERSION, true);
    wp_enqueue_script('stats4u-admin');
    $daten = array();
    foreach (stats4u_cmps() as $k => $c) {
        $daten[$k] = array('wert' => $c['wert'], 'hinweis' => stats4u_cmp_hinweis($c), 'name' => $c['name'], 'pflicht' => $c['art'] === 'pflicht');
    }
    wp_add_inline_script('stats4u-admin', 'window.stats4uCmp=' . wp_json_encode($daten, JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');

    // Feedback: der Browser schickt erst auf "Send feedback" an stats4u.net
    // (STATS4U_RUECKMELDUNG). Die Saetze zu den Antwortcodes stehen hier, uebersetzt.
    $e   = stats4u_einstellungen();
    $spr = strtolower(substr(get_user_locale(), 0, 2));
    wp_add_inline_script('stats4u-admin', 'window.stats4uFb=' . wp_json_encode(array(
        'ziel'    => STATS4U_RUECKMELDUNG,
        'version' => STATS4U_VERSION,
        'lang'    => in_array($spr, stats4u_sprachen(), true) ? $spr : 'en',
        'seite'   => home_url('/'),
        'zaehler' => (string) $e['id'],
        'danke'   => __('Thank you - your message has arrived.', 'stats4u'),
        'kurz'    => __('Please write a little more - at least a few words.', 'stats4u'),
        'mail'    => __('This email address does not look right.', 'stats4u'),
        'zu_oft'  => __('Too many messages from here - please try again in an hour.', 'stats4u'),
        'netz'    => __('stats4u.net could not be reached. Please try again later.', 'stats4u'),
    ), JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');

    // Einstellungen (Menue) und Assistent (Schritte).
    wp_add_inline_script('stats4u-admin', 'window.stats4uAssi=' . wp_json_encode(array(
        /* translators: 1: number of the current step, 2: number of steps */
        'schritt' => __('Step %1$d of %2$d', 'stats4u'),
        'erst'    => __('Choose or create a counter first.', 'stats4u'),
        /* translators: 1: counter number, 2: design number */
        'zaehler' => __('Counter %1$s, design %2$s', 'stats4u'),
        'keineVorschau' => __('The preview image could not be loaded from stats4u.net. The counter on your site is not affected.', 'stats4u'),
        'kopiert' => __('Copied', 'stats4u'),
        'markiert' => __('Copying failed. The text is selected; press Ctrl+C to copy it.', 'stats4u'),
        /* translators: 1: number of characters typed, 2: maximum number of characters */
        'zeichen' => __('%1$s of %2$s characters', 'stats4u'),
        // 1.9.0: Platzvorschau, Consent-Ablauf, ungespeicherte Aenderungen.
        'kurz'    => stats4u_kurztexte(),
        /* translators: 1: where the counter is shown, 2: alignment, 3: on which pages */
        'vorschauSatz' => __('Preview: %1$s, %2$s, %3$s.', 'stats4u'),
        'gezeigt' => __('shown:', 'stats4u'),
        'nichtGezeigt' => __('not shown:', 'stats4u'),
        'deinWerkzeug' => __('your consent tool', 'stats4u'),
        /* translators: %s: list of settings sections, e.g. "Appearance, Placement" */
        'offen'   => __('Unsaved changes in: %s', 'stats4u'),
        'verwerfenFrage' => __('Discard all changes since the page was loaded? The saved settings stay as they are.', 'stats4u'),
        'verwerfenKnopf' => __('Discard changes', 'stats4u'),
        'verworfen' => __('Changes discarded.', 'stats4u'),
    ), JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');
    wp_add_inline_script('stats4u-admin', 'window.stats4uDialog=' . wp_json_encode(array('abbrechen' => __('Cancel', 'stats4u')), JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');

    // "Neue Zaehlernummer anfordern": eine freie Nummer von stats4u.net
    // (action=wpneu, aus dem Browser, erst auf Klick).
    wp_add_inline_script('stats4u-admin', 'window.stats4uNeu=' . wp_json_encode(array(
        'ziel'    => STATS4U_NEUE_NUMMER,
        'lang'    => in_array($spr, stats4u_sprachen(), true) ? $spr : 'en',
        'alt'     => (string) $e['id'],
        'vorlage' => stats4u_code_text(array_merge($e, array('id' => '0'))),
        /* translators: %s: the new counter number */
        'ok'      => __('New counter number %s - it is used as soon as you save.', 'stats4u'),
        'zu_oft'  => __('Too many new numbers from here - please try again in an hour.', 'stats4u'),
        'netz'    => __('stats4u.net could not be reached. Please try again later.', 'stats4u'),
        /* translators: %s: the current counter number */
        'frage'   => __('Request a new counter number? It replaces counter %s in the code below and is used as soon as you save.', 'stats4u'),
        'knopf'   => __('Request a new counter number', 'stats4u'),
    ), JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');
}

function stats4u_seite() {
    // Doppelt gemoppelt und trotzdem richtig: add_options_page prueft die
    // Berechtigung schon, aber die Funktion ist oeffentlich erreichbar.
    if (!current_user_can('manage_options')) { return; }

    $e = stats4u_einstellungen();
    $n = STATS4U_OPTION;

    // Code, den stats4u.net nach dem Assistenten mitschickt. Er fuellt nur das
    // Feld vor - gespeichert wird erst mit dem Knopf, also mit Nonce.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only prefill of a form field; nothing is saved without the nonce-protected form below
    $zurueck = isset($_GET['stats4u_code']) ? sanitize_textarea_field(wp_unslash($_GET['stats4u_code'])) : '';
    $erkannt = ($zurueck !== '') ? stats4u_code_lesen($zurueck) : null;
    // Zurueck vom Assistenten: gleich so zeigen, wie es nach dem Speichern
    // aussieht - Vorschau und Auswahlfelder aus dem neuen Code. Bis 1.4.0
    // stand hier die ALTE Vorschau, und der neue Entwurf schien verloren
    // (gemeldet am 24.09.2026). Gespeichert wird weiter erst mit dem Knopf.
    $neu = ($erkannt && $erkannt['fehler'] === '');
    // Der gespeicherte Code - daran erkennt stats4u_saeubern(), ob das Feld
    // geaendert wurde (stats4u_code_geaendert).
    $code_vorher = stats4u_code_text($e);
    if ($neu) { $e = stats4u_mit_code($e, $erkannt); }

    $groessen = array(50, 75, 100, 125, 150, 200, 300);
    if (!in_array((int) $e['gr'], $groessen, true)) { $groessen[] = (int) $e['gr']; sort($groessen); }
    $sprachnamen = array(
        'pl' => 'Polski', 'en' => 'English', 'de' => 'Deutsch', 'es' => 'Español', 'fr' => 'Français',
        'it' => 'Italiano', 'pt' => 'Português', 'ru' => 'Русский', 'uk' => 'Українська', 'zh' => '中文',
        'ja' => '日本語', 'nl' => 'Nederlands', 'ko' => '한국어', 'bg' => 'Български', 'ro' => 'Română',
        'id' => 'Bahasa Indonesia', 'ar' => 'العربية', 'tr' => 'Türkçe', 'cs' => 'Čeština',
    );
    $erkannte_cmps = stats4u_cmps_erkannt();
    $alle_cmps = stats4u_cmps();
    uasort($alle_cmps, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
    // Noch nie gespeichert und genau ein Consent-Werkzeug aktiv: vorschlagen.
    // Wer "sofort laden" will, waehlt das bewusst und speichert.
    if (get_option(STATS4U_OPTION) === false && count($erkannte_cmps) === 1) {
        $e['consent'] = $erkannte_cmps[0];
    }
    $cmp_jetzt = stats4u_cmp($e);
    $sprache_seite = strtolower(substr(get_locale(), 0, 2));
    $ansicht = stats4u_ansicht();
    ?>
    <div class="wrap s4u-admin s4u-ansicht-<?php echo esc_attr($ansicht); ?>">
        <div class="s4u-kopf">
            <h1><?php echo esc_html__('Stats4U Visitor Counter', 'stats4u'); ?></h1>
            <span class="s4u-version"><?php echo esc_html(STATS4U_VERSION); ?></span>
            <?php if ($ansicht === 'eigen') : ?>
            <a class="button s4u-kopf-knopf" href="<?php echo esc_url(stats4u_ansicht_url('assistent')); ?>"><?php echo esc_html__('Restart wizard', 'stats4u'); ?></a>
            <?php elseif ($ansicht === 'assistent') : ?>
            <a class="button s4u-kopf-knopf" href="<?php echo esc_url(stats4u_ansicht_url('eigen')); ?>"><?php echo esc_html__('Custom configuration', 'stats4u'); ?></a>
            <?php endif; ?>
        </div>
        <?php
        // Eine schlichte Zeile unter der Ueberschrift (bis 1.7.1 eine grosse
        // Leiste im Design von stats4u.net).
        ?>
        <p class="description s4u-unterzeile"><?php echo esc_html__('Your visitor counter from stats4u.net.', 'stats4u'); ?></p>
        <?php
        // Hierhin setzt WordPress seine Hinweise ("Settings saved."). Ohne den
        // Anker landeten sie hinter der Ueberschrift, mitten in der Kopfzeile
        // zwischen Name und Fassung (Bildschirmfoto vom 25.09.2026).
        ?>
        <hr class="wp-header-end">

        <?php if ($ansicht === 'start') : ?>
        <?php stats4u_teil_start(); ?>
    </div>
        <?php return; endif; ?>

        <?php $cmp_fehlt = ($cmp_jetzt && $cmp_jetzt['art'] === 'pflicht' && stats4u_consent_wert($e, $cmp_jetzt) === ''); ?>
        <?php $cmp_ohne = stats4u_cmp_ohne_plugin($e, $erkannte_cmps); ?>
        <?php if ($cmp_ohne !== '') : ?>
        <div class="notice notice-warning"><p><?php
            echo esc_html(sprintf(
                $cmp_ohne === 'sofort'
                    /* translators: %s: name of a consent tool */
                    ? __('%s is not active as a plugin on this site. Unless it is loaded in another way, the counter loads without asking for consent.', 'stats4u')
                    /* translators: %s: name of a consent tool */
                    : __('%s is not active as a plugin on this site. Unless it is loaded in another way, the counter never loads.', 'stats4u'),
                $cmp_jetzt['name']
            ));
        ?></p></div>
        <?php endif; ?>
        <?php if ($cmp_fehlt) : ?>
        <div class="notice notice-warning"><p><?php
            echo esc_html(sprintf(
                /* translators: %s: name of a consent tool */
                __('%s needs the ID it uses for statistics (see "Category or service" below). Until you enter it, the counter does not load.', 'stats4u'),
                $cmp_jetzt['name']
            ));
        ?></p></div>
        <?php endif; ?>

        <?php if ($erkannt && $erkannt['fehler'] === '') : ?>
        <div class="notice notice-success"><p><?php
            echo esc_html(sprintf(
                $ansicht === 'assistent'
                    /* translators: 1: counter number, 2: design number */
                    ? __('Received from stats4u.net: counter %1$s, design %2$s. Continue with "Next".', 'stats4u')
                    /* translators: 1: counter number, 2: design number */
                    : __('Received from stats4u.net: counter %1$s, design %2$s. Click "Save Changes" to use it.', 'stats4u'),
                $erkannt['id'], $erkannt['style'] !== '' ? $erkannt['style'] : $e['style']
            ));
        ?></p></div>
        <?php elseif ($erkannt) : ?>
        <div class="notice notice-warning"><p><?php echo esc_html(stats4u_fehlertext($erkannt['fehler'])); ?></p></div>
        <?php elseif ($e['id'] === '') : ?>
        <div class="notice notice-info"><p><?php
            echo esc_html__('Paste the code you got on stats4u.net below - or create a free counter there first. No sign-up.', 'stats4u');
        ?></p></div>
        <?php endif; ?>

        <?php
        // Assistent und Einstellungen sind DASSELBE Formular mit denselben vier
        // Teilen - nur der Rahmen unterscheidet sich: Schrittleiste mit
        // Zurueck/Weiter oder Menue mit einem Teil zur Zeit. Das Skript dazu
        // steht in stats4u_admin_skript; ohne Skript stehen alle Teile
        // untereinander wie bis 1.4.0, und nichts geht verloren.
        ?>
        <div class="s4u-rahmen" id="s4u_rahmen" data-ansicht="<?php echo esc_attr($ansicht); ?>">
            <?php if ($ansicht === 'assistent') : ?>
            <ol class="s4u-schritte" id="s4u_schritte">
                <?php foreach (array(1 => __('Counter', 'stats4u'), 2 => __('Appearance', 'stats4u'), 3 => __('Placement', 'stats4u'),
                                     4 => __('Consent', 'stats4u'), 5 => __('Done', 'stats4u')) as $nr => $name) : ?>
                <li data-schritt="<?php echo esc_attr($nr); ?>"><span class="s4u-schritt-nr"><?php echo esc_html($nr); ?></span><span class="s4u-schritt-name"><?php echo esc_html($name); ?></span></li>
                <?php endforeach; ?>
            </ol>
            <?php else : ?>
            <nav class="s4u-menue" aria-label="<?php echo esc_attr__('Settings sections', 'stats4u'); ?>">
                <?php foreach (array('zaehler' => __('Your counter', 'stats4u'), 'aussehen' => __('Appearance', 'stats4u'),
                                     'platz' => __('Placement', 'stats4u'), 'consent' => __('Consent', 'stats4u'),
                                     'feedback' => __('Feedback', 'stats4u')) as $teil => $name) : ?>
                <a href="#s4u-teil-<?php echo esc_attr($teil); ?>" data-teil="<?php echo esc_attr($teil); ?>"><?php
                    echo wp_kses(stats4u_menue_bild($teil), stats4u_svg_erlaubt());
                    ?><span><?php echo esc_html($name); ?></span><span class="s4u-geaendert" hidden><span class="screen-reader-text"><?php echo esc_html__('(unsaved changes)', 'stats4u'); ?></span></span><?php
                    // Ein Punkt am Menuepunkt, solange dort etwas fehlt (wie der Hinweis oben).
                    if ($teil === 'consent' && ($cmp_fehlt || $cmp_ohne !== '')) : ?><span class="s4u-punkt" aria-hidden="true"></span><span class="screen-reader-text"><?php echo esc_html__('(needs attention)', 'stats4u'); ?></span><?php endif; ?></a>
                <?php endforeach; ?>
            </nav>
            <?php endif; ?>
            <div class="s4u-inhalt">
        <form action="options.php" method="post" id="s4u_form">
            <?php if ($ansicht === 'assistent') : ?>
            <?php
            // Wie settings_fields(), aber mit eigenem Rueckweg: nach dem
            // letzten Schritt geht es in die Einstellungen, nicht wieder an
            // den Anfang des Assistenten - mit der Nonce der Ansicht, damit
            // sie sich "Einstellungen" merkt (stats4u_ansicht).
            ?>
            <input type="hidden" name="option_page" value="stats4u_gruppe">
            <input type="hidden" name="action" value="update">
            <?php wp_nonce_field('stats4u_gruppe-options', '_wpnonce', false); ?>
            <input type="hidden" name="_wp_http_referer" value="<?php echo esc_url(stats4u_ansicht_url('eigen')); ?>">
            <?php else : ?>
            <?php settings_fields('stats4u_gruppe'); ?>
            <?php endif; ?>

            <?php
            // --- Der Zaehler: Vorschau auf einer Buehne, Nummer, Knopf zum
            // Assistenten, darunter das Feld fuer den Code. Die Vorschau zieht
            // Groesse, Sprache und hell/dunkel beim Umstellen nach (Skript in
            // stats4u_admin_skript); die Bausteine stehen an der Vorschau.
            ?>
            <section class="<?php echo esc_attr('s4u-karte s4u-teil' . ($neu ? ' s4u-neu' : '')); ?>" id="s4u-teil-zaehler" data-schritt="1">
                <h2><?php echo esc_html__('Your counter', 'stats4u'); ?></h2>
                <div class="s4u-zaehler">
                    <?php if ($e['id'] !== '') : ?>
                    <div class="<?php echo esc_attr('s4u-buehne' . ($e['dark'] === '1' ? ' s4u-dunkel' : '')); ?>" id="s4u_buehne">
                        <img id="s4u_vorschau" src="<?php echo esc_url(stats4u_bildadresse($e, true)); ?>" alt="<?php echo esc_attr__('Preview of the Stats4U counter', 'stats4u'); ?>"
                             data-basis="<?php echo esc_url('https://www.stats4u.net/c/' . rawurlencode($e['id']) . '-' . rawurlencode($e['style']) . '.png'); ?>"
                             data-params="<?php echo esc_attr(wp_json_encode((object) (is_array($e['params']) ? $e['params'] : array()))); ?>"
                             data-seite="<?php echo esc_attr(in_array($sprache_seite, stats4u_sprachen(), true) ? $sprache_seite : ''); ?>">
                    </div>
                    <?php endif; ?>
                    <div class="s4u-zaehler-info">
                        <?php if ($e['id'] !== '') : ?>
                        <p class="s4u-nr" id="s4u_nr"><?php
                            echo esc_html(sprintf(
                                /* translators: 1: counter number, 2: design number */
                                __('Counter %1$s, design %2$s', 'stats4u'), $e['id'], $e['style']
                            ));
                        ?></p>
                        <p class="description"><?php echo esc_html__('Preview - not counted.', 'stats4u'); ?></p>
                        <?php if ($ansicht === 'eigen') :
                            // Ueberblick der gespeicherten Wahl - ein Blick statt vier Menuepunkte.
                            $kurz_platz = stats4u_kurztexte()['platz'];
                            if ($e['consent'] === 'eigen') {
                                $kurz_laden = __('after consent in another tool', 'stats4u');
                            } elseif ($cmp_jetzt) {
                                /* translators: %s: name of a consent tool */
                                $kurz_laden = sprintf(__('after consent in %s', 'stats4u'), $cmp_jetzt['name']);
                            } else {
                                $kurz_laden = __('right away', 'stats4u');
                            }
                            $ueberblick = array(
                                array('location', __('Shown:', 'stats4u'), $kurz_platz[$e['platz']] ?? $kurz_platz['unter'], false),
                                array('shield', __('Loads:', 'stats4u'), $kurz_laden, $cmp_fehlt || $cmp_ohne !== ''),
                                array('chart-bar', __('Counts:', 'stats4u'), $e['metrik'] === 'uniq' ? __('unique visitors', 'stats4u') : __('every page view', 'stats4u'), false),
                            );
                            ?>
                        <ul class="s4u-ueberblick" aria-label="<?php echo esc_attr__('Current settings', 'stats4u'); ?>">
                            <?php foreach ($ueberblick as $u) : ?>
                            <li<?php if ($u[3]) : ?> class="s4u-achtung"<?php endif; ?>><span class="dashicons dashicons-<?php echo esc_attr($u[0]); ?>" aria-hidden="true"></span><b><?php echo esc_html($u[1]); ?></b> <?php echo esc_html($u[2]); ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($neu && $ansicht !== 'assistent') : ?>
                        <p class="s4u-aktionen"><?php submit_button(null, 'primary', 'submit', false, array('id' => 'stats4u-sofort')); ?></p>
                        <?php endif; ?>
                        <p class="s4u-aktionen"><a class="<?php echo esc_attr('button' . ($e['id'] === '' ? ' button-primary' : '')); ?>" href="<?php echo esc_url(stats4u_erstellen_url()); ?>"><?php
                            echo esc_html__('Create a free counter on stats4u.net', 'stats4u'); ?></a>
                            <?php // Eine freie Nummer direkt von stats4u.net (action=wpneu), im Entwurf, der gerade eingestellt ist. ?>
                            <button type="button" class="button" id="s4u_neu_nr"><?php echo esc_html__('Request a new counter number', 'stats4u'); ?></button></p>
                        <p class="s4u-status" id="s4u_neu_status" role="status" aria-live="polite"></p>
                        <p class="description"><?php
                            echo esc_html__('At the end, a button brings the code back here.', 'stats4u');
                        ?></p>
                        <p class="s4u-status s4u-fehler" id="s4u_assi_fehler" role="alert" hidden></p>
                    </div>
                </div>
                <?php
                // Im Feld steht der ganze Code des Zaehlers, nach der Rueckkehr vom
                // Assistenten schon der neue - nur ein Code, den der Assistent nicht
                // lesen konnte, bleibt so stehen, wie er kam. Wer ihn aendert oder
                // ersetzt, wechselt Zaehler oder Entwurf.
                $code_feld = ($zurueck !== '' && !$neu) ? $zurueck : stats4u_code_text($e);
                ?>
                <details class="s4u-code" open>
                    <summary><?php echo esc_html($e['id'] === '' ? __('Paste your code', 'stats4u') : __('Your code', 'stats4u')); ?></summary>
                    <label class="screen-reader-text" for="s4u_code"><?php echo esc_html__('Code from stats4u.net', 'stats4u'); ?></label>
                    <textarea name="<?php echo esc_attr($n); ?>[code]" id="s4u_code" rows="4" class="large-text code" spellcheck="false"
                        placeholder="&lt;script src=&quot;https://www.stats4u.net/s4u.js&quot; data-id=&quot;12345&quot; data-style=&quot;950&quot; async&gt;&lt;/script&gt;"><?php
                        echo esc_textarea($code_feld); ?></textarea>
                    <input type="hidden" name="<?php echo esc_attr($n); ?>[code_vorher]" value="<?php echo esc_attr($code_vorher); ?>">
                    <p class="description"><?php
                        echo esc_html__('Paste the HTML, BBCode or image address from stats4u.net - or just the counter number. Design, colors, size and everything else you set there come along.', 'stats4u');
                    ?></p>
                </details>
            </section>

            <section class="s4u-karte s4u-teil" id="s4u-teil-aussehen" data-schritt="2">
                <h2><?php echo esc_html__('Appearance', 'stats4u'); ?></h2>
                <div class="s4u-felder">
                    <div class="s4u-feld">
                        <label class="s4u-lab" for="s4u_gr"><?php echo esc_html__('Size', 'stats4u'); ?></label>
                        <div>
                            <select name="<?php echo esc_attr($n); ?>[gr]" id="s4u_gr">
                                <?php foreach ($groessen as $g) : ?>
                                <option value="<?php echo esc_attr($g); ?>" <?php selected((int) $e['gr'], $g); ?>><?php echo esc_html($g . ' %'); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php echo esc_html__('Sharp at any size for the modern designs. The classic pixel designs keep their original size.', 'stats4u'); ?></p>
                        </div>
                    </div>
                    <div class="s4u-feld">
                        <label class="s4u-lab" for="s4u_sprache"><?php echo esc_html__('Language of the counter', 'stats4u'); ?></label>
                        <div>
                            <select name="<?php echo esc_attr($n); ?>[sprache]" id="s4u_sprache">
                                <option value="" <?php selected($e['sprache'], ''); ?>><?php echo esc_html__('as set on stats4u.net', 'stats4u'); ?></option>
                                <option value="site" <?php selected($e['sprache'], 'site'); ?>><?php echo esc_html__('the language of each page', 'stats4u'); ?></option>
                                <?php foreach ($sprachnamen as $code => $name) : ?>
                                <option value="<?php echo esc_attr($code); ?>" <?php selected($e['sprache'], $code); ?>><?php echo esc_html($name); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="s4u-feld">
                        <span class="s4u-lab" id="s4u_dark_lab"><?php echo esc_html__('Dark mode', 'stats4u'); ?></span>
                        <div class="s4u-segment" role="radiogroup" aria-labelledby="s4u_dark_lab"><?php
                            $modi = array(
                                'auto' => __('follow the device', 'stats4u'),
                                '0'    => __('always light', 'stats4u'),
                                '1'    => __('always dark', 'stats4u'),
                            );
                            foreach ($modi as $wert => $beschriftung) : ?>
                            <label><input type="radio" name="<?php echo esc_attr($n); ?>[dark]" value="<?php echo esc_attr($wert); ?>" <?php checked($e['dark'], $wert); ?>><span><?php echo esc_html($beschriftung); ?></span></label>
                            <?php endforeach; ?></div>
                    </div>
                    <div class="s4u-feld">
                        <span class="s4u-lab" id="s4u_metrik_lab"><?php echo esc_html__('Count', 'stats4u'); ?></span>
                        <div class="s4u-segment" role="radiogroup" aria-labelledby="s4u_metrik_lab">
                            <label><input type="radio" name="<?php echo esc_attr($n); ?>[metrik]" value="" <?php checked($e['metrik'], ''); ?>><span><?php echo esc_html__('every page view', 'stats4u'); ?></span></label>
                            <label><input type="radio" name="<?php echo esc_attr($n); ?>[metrik]" value="uniq" <?php checked($e['metrik'], 'uniq'); ?>><span><?php echo esc_html__('unique visitors', 'stats4u'); ?></span></label>
                        </div>
                    </div>
                    <?php
                    // Kein Schalter "Link" mehr (bis 1.4.0: ab Werk aus). Den Verweis
                    // auf die Statistikseite setzt s4u.js, also der Dienst - wie auf
                    // jeder Seite mit dem Code von stats4u.net. Steht der Zaehler dort
                    // auf "nicht oeffentlich", verweist er auf die Startseite.
                    ?>
                </div>
            </section>

            <section class="s4u-karte s4u-teil" id="s4u-teil-platz" data-schritt="3">
                <h2><?php echo esc_html__('Placement', 'stats4u'); ?></h2>
                <div class="s4u-felder">
                    <div class="s4u-feld s4u-feld-breit">
                        <span class="s4u-lab" id="s4u_platz_lab"><?php echo esc_html__('Where to show it', 'stats4u'); ?></span>
                        <div>
                            <div class="s4u-plaetze" role="radiogroup" aria-labelledby="s4u_platz_lab"><?php
                                $plaetze = array(
                                    'unter'  => __('below your theme\'s footer (recommended)', 'stats4u'),
                                    'im'     => __('inside your theme\'s footer, at its end', 'stats4u'),
                                    'ende'   => __('at the very end of the page', 'stats4u'),
                                    'inhalt' => __('below the content of posts and pages', 'stats4u'),
                                    'ecke_r' => __('fixed in the bottom right corner', 'stats4u'),
                                    'ecke_l' => __('fixed in the bottom left corner', 'stats4u'),
                                    'aus'    => __('nowhere automatically - I place it myself', 'stats4u'),
                                );
                                foreach ($plaetze as $wert => $beschriftung) : ?>
                                <label class="s4u-platz">
                                    <?php echo wp_kses(stats4u_platz_bild($wert), stats4u_svg_erlaubt()); ?>
                                    <span class="s4u-platz-zeile"><input type="radio" name="<?php echo esc_attr($n); ?>[platz]" value="<?php echo esc_attr($wert); ?>" <?php checked($e['platz'], $wert); ?>><span><?php echo esc_html($beschriftung); ?></span></span>
                                </label>
                                <?php endforeach; ?></div>
                            <p class="description"><?php
                                echo esc_html__('To place it yourself, use the block "Stats4U counter" or the shortcode [stats4u] - for example in a footer widget.', 'stats4u');
                            ?></p>
                            <p class="s4u-kopieren"><code id="s4u_kurzcode" class="s4u-snippet">[stats4u]</code><?php stats4u_kopierknopf('s4u_kurzcode'); ?></p>
                            <p class="description s4u-kopieren"><?php
                                // Fuer Entwickler, damit niemand suchen muss: ein Kurzcode, der als
                                // Text in einer PHP-Datei steht, wird nicht ausgewertet. Ein Klick
                                // markiert den ganzen Aufruf (.s4u-snippet), der Knopf kopiert ihn.
                                echo wp_kses(sprintf(
                                    /* translators: %s: a line of PHP code */
                                    esc_html__('In a theme template (PHP): %s', 'stats4u'),
                                    '<code class="s4u-snippet" id="s4u_php">' . esc_html("<?php echo do_shortcode( '[stats4u]' ); ?>") . '</code>'
                                ), array('code' => array('class' => true, 'id' => true)));
                                stats4u_kopierknopf('s4u_php');
                            ?></p>
                        </div>
                    </div>
                    <div class="s4u-feld" id="s4u_ausrichtung_zeile"<?php if (in_array($e['platz'], array('ecke_r', 'ecke_l', 'aus'), true)) : ?> hidden<?php endif; ?>>
                        <span class="s4u-lab" id="s4u_ausrichtung_lab"><?php echo esc_html__('Alignment', 'stats4u'); ?></span>
                        <div class="s4u-segment" role="radiogroup" aria-labelledby="s4u_ausrichtung_lab"><?php
                            $seiten = array('left' => __('left', 'stats4u'), 'center' => __('center', 'stats4u'), 'right' => __('right', 'stats4u'));
                            foreach ($seiten as $wert => $beschriftung) : ?>
                            <label><input type="radio" name="<?php echo esc_attr($n); ?>[ausrichtung]" value="<?php echo esc_attr($wert); ?>" <?php checked($e['ausrichtung'], $wert); ?>><span><?php echo esc_html($beschriftung); ?></span></label>
                            <?php endforeach; ?></div>
                    </div>
                    <div class="s4u-feld">
                        <span class="s4u-lab" id="s4u_wo_lab"><?php echo esc_html__('On which pages', 'stats4u'); ?></span>
                        <div class="s4u-segment s4u-segment-stapel" role="radiogroup" aria-labelledby="s4u_wo_lab"><?php
                            $wo = array('alle' => __('on all pages', 'stats4u'), 'start' => __('only on the front page', 'stats4u'),
                                        'einzeln' => __('only on single posts and pages', 'stats4u'));
                            foreach ($wo as $wert => $beschriftung) : ?>
                            <label><input type="radio" name="<?php echo esc_attr($n); ?>[wo]" value="<?php echo esc_attr($wert); ?>" <?php checked($e['wo'], $wert); ?>><span><?php echo esc_html($beschriftung); ?></span></label>
                            <?php endforeach; ?></div>
                    </div>
                    <?php stats4u_platz_vorschau($e); ?>
                </div>
            </section>

            <section class="s4u-karte s4u-teil" id="s4u-teil-consent" data-schritt="4">
                <h2><?php echo esc_html__('Consent', 'stats4u'); ?></h2>
                <div class="s4u-felder">
                    <div class="s4u-feld">
                        <label class="s4u-lab" for="s4u_consent"><?php echo esc_html__('Load the counter', 'stats4u'); ?></label>
                        <div>
                            <select name="<?php echo esc_attr($n); ?>[consent]" id="s4u_consent">
                                <option value="" <?php selected($e['consent'], ''); ?>><?php echo esc_html__('right away - I use no consent tool', 'stats4u'); ?></option>
                                <?php if ($erkannte_cmps) : ?>
                                <optgroup label="<?php echo esc_attr__('Found on this site', 'stats4u'); ?>">
                                    <?php foreach ($erkannte_cmps as $k) : ?>
                                    <option value="<?php echo esc_attr($k); ?>" <?php selected($e['consent'], $k); ?>><?php
                                        echo esc_html(sprintf(
                                            /* translators: %s: name of a consent tool */
                                            __('after consent in %s', 'stats4u'),
                                            $alle_cmps[$k]['name']
                                        )); ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                                <?php endif; ?>
                                <optgroup label="<?php echo esc_attr__('Consent tools', 'stats4u'); ?>">
                                    <?php foreach ($alle_cmps as $k => $c) : if (in_array($k, $erkannte_cmps, true)) { continue; } ?>
                                    <option value="<?php echo esc_attr($k); ?>" <?php selected($e['consent'], $k); ?>><?php
                                        echo esc_html(sprintf(
                                            /* translators: %s: name of a consent tool */
                                            __('after consent in %s', 'stats4u'),
                                            $c['name']
                                        )); ?></option>
                                    <?php endforeach; ?>
                                    <option value="eigen" <?php selected($e['consent'], 'eigen'); ?>><?php echo esc_html__('after consent in another tool - enter its attributes', 'stats4u'); ?></option>
                                </optgroup>
                            </select>
                            <p class="description"><?php
                                echo esc_html__('With a consent tool, visitors who decline are not counted - your numbers will be lower.', 'stats4u');
                            ?></p>
                        </div>
                    </div>
                    <div class="s4u-feld" id="s4u_wert_zeile"<?php if ($e['consent'] === '' || $e['consent'] === 'eigen') : ?> hidden<?php endif; ?>>
                        <label class="s4u-lab" for="s4u_consent_wert"><?php echo esc_html__('Category or service', 'stats4u'); ?></label>
                        <div>
                            <input name="<?php echo esc_attr($n); ?>[consent_wert]" id="s4u_consent_wert" type="text" class="regular-text"
                                   value="<?php echo esc_attr($e['consent_wert']); ?>"
                                   placeholder="<?php echo esc_attr($cmp_jetzt ? $cmp_jetzt['wert'] : ''); ?>">
                            <p class="description" id="s4u_wert_hinweis"><?php
                                echo esc_html($cmp_jetzt && $e['consent'] !== 'eigen'
                                    ? stats4u_cmp_hinweis($cmp_jetzt)
                                    : __('Leave empty for the usual one of your tool. If your tool works with named services, enter the name you gave Stats4U there.', 'stats4u'));
                            ?></p>
                        </div>
                    </div>
                    <div class="s4u-feld" id="s4u_eigen_zeile"<?php if ($e['consent'] !== 'eigen') : ?> hidden<?php endif; ?>>
                        <label class="s4u-lab" for="s4u_consent_eigen"><?php echo esc_html__('Attributes', 'stats4u'); ?></label>
                        <div>
                            <input name="<?php echo esc_attr($n); ?>[consent_eigen]" id="s4u_consent_eigen" type="text" class="large-text code"
                                   value="<?php echo esc_attr($e['consent_eigen']); ?>" placeholder='type="text/plain" data-category="statistics"'>
                            <p class="description"><?php
                                echo esc_html__('What your consent tool wants on a script it should only run after consent. Allowed: type, class and data-* attributes.', 'stats4u');
                            ?></p>
                        </div>
                    </div>
                    <?php stats4u_consent_fluss($e, $cmp_jetzt, $cmp_fehlt); ?>
                </div>
                <?php if ($e['id'] !== '') : ?>
                <p class="description s4u-karte-fuss"><?php
                    echo wp_kses(stats4u_satz_mit_link(
                        /* translators: %s: link to the ready-made privacy paragraph */
                        esc_html__('A paragraph for your privacy policy is at %s.', 'stats4u'),
                        'https://www.stats4u.net/privacy-embed?s4uid=' . rawurlencode($e['id']), 'stats4u.net/privacy-embed'
                    ), stats4u_erlaubt_link());
                ?></p>
                <?php endif; ?>
            </section>

            <?php if ($ansicht === 'assistent') : ?>
            <?php // Letzter Schritt: was gleich gespeichert wird. Das Skript fuellt es aus dem Formular. ?>
            <section class="s4u-karte s4u-teil" id="s4u-teil-fertig" data-schritt="5">
                <h2><?php echo esc_html__('Done', 'stats4u'); ?></h2>
                <div class="s4u-zaehler">
                    <div class="s4u-buehne" id="s4u_buehne_2" hidden><img id="s4u_vorschau_2" alt="<?php echo esc_attr__('Preview of the Stats4U counter', 'stats4u'); ?>"></div>
                    <dl class="s4u-zusammen">
                        <dt><?php echo esc_html__('Counter', 'stats4u'); ?></dt><dd id="s4u_z_zaehler"></dd>
                        <dt><?php echo esc_html__('Where to show it', 'stats4u'); ?></dt><dd id="s4u_z_platz"></dd>
                        <dt><?php echo esc_html__('Load the counter', 'stats4u'); ?></dt><dd id="s4u_z_consent"></dd>
                    </dl>
                </div>
                <p class="s4u-karte-fuss"><?php echo esc_html__('Save to put the counter on your site. You can change everything later - or run this wizard again.', 'stats4u'); ?></p>
            </section>
            <?php endif; ?>

            <div class="s4u-leiste" id="s4u_leiste">
                <?php if ($ansicht === 'assistent') : ?>
                <button type="button" class="button s4u-zurueck" id="s4u_zurueck"><?php echo esc_html__('Back', 'stats4u'); ?></button>
                <span class="s4u-schritt-text" id="s4u_schritt_text" aria-live="polite"></span>
                <button type="button" class="button button-primary s4u-weiter" id="s4u_weiter"><?php echo esc_html__('Next', 'stats4u'); ?></button>
                <?php submit_button(__('Save and finish', 'stats4u'), 'primary', 'submit', false, array('id' => 's4u_fertig')); ?>
                <?php else : ?>
                <?php submit_button(null, 'primary', 'submit', false); ?>
                <?php // Gespeichert-Haken und ungespeicherte Aenderungen - admin.js blendet sie ein. ?>
                <span class="s4u-gespeichert" id="s4u_gespeichert" hidden><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M7 12.5l3.2 3.2L17 9"/></svg><?php echo esc_html__('Saved', 'stats4u'); ?></span>
                <span class="s4u-offen" id="s4u_offen" role="status" aria-live="polite"></span>
                <button type="button" class="button-link s4u-verwerfen" id="s4u_verwerfen" hidden><?php echo esc_html__('Discard changes', 'stats4u'); ?></button>
                <?php endif; ?>
            </div>
        </form>

        <?php if ($ansicht === 'eigen') : ?>
        <?php
        // --- Rueckmeldung an stats4u.net. Ein eigenes Formular ausserhalb des
        // Einstellungsformulars (Formulare lassen sich nicht schachteln); es
        // schickt der Browser per fetch (admin.js), nie der Server
        // der Seite - so steht es in der readme. Seitenadresse und Zaehler nur
        // mit Haken: ab Werk geht nichts mit, was niemand angeklickt hat.
        ?>
        <section class="s4u-karte s4u-teil" id="s4u-teil-feedback">
            <h2><?php echo esc_html__('Feedback', 'stats4u'); ?></h2>
            <form id="s4u_fb_form" novalidate>
                <p class="s4u-fb-einleitung"><?php echo esc_html__('Missing something, found a bug, or have an idea? Write to us - every message is read.', 'stats4u'); ?></p>
                <div class="s4u-felder">
                    <div class="s4u-feld">
                        <label class="s4u-lab" for="s4u_fb_text"><?php echo esc_html__('Your message', 'stats4u'); ?></label>
                        <div>
                            <textarea id="s4u_fb_text" rows="5" class="large-text" maxlength="5000" aria-describedby="s4u_fb_zaehler"></textarea>
                            <p class="s4u-fb-zaehler" id="s4u_fb_zaehler"></p>
                        </div>
                    </div>
                    <div class="s4u-feld">
                        <label class="s4u-lab" for="s4u_fb_mail"><?php echo esc_html__('Email for an answer (optional)', 'stats4u'); ?></label>
                        <input type="email" id="s4u_fb_mail" class="regular-text" maxlength="190" autocomplete="email">
                    </div>
                    <div class="s4u-feld">
                        <span class="s4u-lab" aria-hidden="true"></span>
                        <label class="s4u-fb-haken"><input type="checkbox" id="s4u_fb_seite"> <span><?php
                            echo esc_html__('Also send my site address and counter number', 'stats4u'); ?>
                            <span class="description">(<?php echo esc_html(home_url('/') . ($e['id'] !== '' ? ', ' . $e['id'] : '')); ?>)</span></span></label>
                    </div>
                </div>
                <div class="s4u-fb-senden">
                    <button type="submit" class="button button-primary" id="s4u_fb_knopf"><?php echo esc_html__('Send feedback', 'stats4u'); ?></button>
                    <span id="s4u_fb_status" role="status" aria-live="polite"></span>
                </div>
                <p class="description s4u-fb-hinweis"><?php
                    echo wp_kses(sprintf(
                        /* translators: %s: link "Privacy policy" to stats4u.net */
                        esc_html__('Your browser sends the message to stats4u.net, together with the plugin version and the language of this page. %s', 'stats4u'),
                        '<a href="https://www.stats4u.net/privacy" target="_blank" rel="noopener">' . esc_html__('Privacy policy', 'stats4u') . '</a>'
                    ), stats4u_erlaubt_link());
                ?></p>
            </form>
        </section>
        <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
}

/**
 * Welche Ansicht? 'start' (Auswahl beim ersten Aufruf), 'assistent' oder
 * 'eigen' (Einstellungen mit Menue).
 *
 * Gewaehlt per ?ansicht=, gemerkt je Nutzer - auch damit der Rueckweg vom
 * Assistenten auf stats4u.net (der nur ?page=stats4u kennt) in der Ansicht
 * weitergeht, aus der jemand losgegangen ist. Die Auswahl erscheint, solange
 * dieser Nutzer noch nichts gewaehlt hat.
 *
 * Gemerkt wird nur mit gueltiger Nonce - die Links der Seite tragen sie
 * (stats4u_ansicht_url). Ein fremder Link darf eine Ansicht zeigen, aber
 * nicht umstellen, was sich dieser Nutzer gemerkt hat. Bis 1.5.0 schrieb
 * jeder Aufruf mit ?ansicht= in die Nutzerdaten.
 */
function stats4u_ansicht() {
    $uid  = get_current_user_id();
    $echt = isset($_GET['stats4u_nonce'])
         && wp_verify_nonce(sanitize_key(wp_unslash($_GET['stats4u_nonce'])), 'stats4u_ansicht');
    $wunsch = isset($_GET['ansicht']) ? sanitize_key(wp_unslash($_GET['ansicht'])) : '';
    if (in_array($wunsch, array('start', 'assistent', 'eigen'), true)) {
        if ($echt && $wunsch !== 'start') { update_user_meta($uid, 'stats4u_ansicht', $wunsch); }
        return $wunsch;
    }
    $gemerkt = (string) get_user_meta($uid, 'stats4u_ansicht', true);
    return in_array($gemerkt, array('assistent', 'eigen'), true) ? $gemerkt : 'start';
}

/** Die Adresse einer Ansicht der Einstellungsseite, mit der Nonce zum Merken. */
function stats4u_ansicht_url($ansicht) {
    return add_query_arg(array('ansicht' => $ansicht, 'stats4u_nonce' => wp_create_nonce('stats4u_ansicht')),
                         admin_url('options-general.php?page=stats4u'));
}

/** Die Auswahl beim ersten Aufruf: Assistent oder Einstellungen. */
function stats4u_teil_start() {
    ?>
    <div class="s4u-start">
        <h2><?php echo esc_html__('How do you want to set up your counter?', 'stats4u'); ?></h2>
        <div class="s4u-wahl">
            <a class="s4u-wahl-karte s4u-empfohlen" href="<?php echo esc_url(stats4u_ansicht_url('assistent')); ?>">
                <span class="s4u-marke"><?php echo esc_html__('Recommended', 'stats4u'); ?></span>
                <svg class="s4u-wahl-bild" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><circle cx="10" cy="24" r="6"/><circle cx="24" cy="24" r="6"/><circle cx="38" cy="24" r="6" class="s4u-leer"/><path d="M16 24h2M30 24h2"/></svg>
                <strong><?php echo esc_html__('Wizard', 'stats4u'); ?></strong>
                <span class="s4u-wahl-text"><?php echo esc_html__('Step by step, with a live preview - about two minutes.', 'stats4u'); ?></span>
                <span class="button button-primary"><?php echo esc_html__('Start the wizard', 'stats4u'); ?></span>
            </a>
            <a class="s4u-wahl-karte" href="<?php echo esc_url(stats4u_ansicht_url('eigen')); ?>">
                <svg class="s4u-wahl-bild" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><path d="M8 14h32M8 24h32M8 34h32"/><circle cx="18" cy="14" r="4"/><circle cx="32" cy="24" r="4"/><circle cx="14" cy="34" r="4"/></svg>
                <strong><?php echo esc_html__('Custom configuration', 'stats4u'); ?></strong>
                <span class="s4u-wahl-text"><?php echo esc_html__('All settings on one page, sorted in a menu.', 'stats4u'); ?></span>
                <span class="button"><?php echo esc_html__('Open the settings', 'stats4u'); ?></span>
            </a>
        </div>
    </div>
    <?php
}

/**
 * Die Kurztexte fuer Platz, Ausrichtung und Seiten - fuer den Ueberblick, die
 * Platzvorschau und ihre Textfassung (admin.js zieht sie beim Umstellen nach).
 */
function stats4u_kurztexte() {
    return array(
        'platz' => array(
            'unter' => __('below the footer', 'stats4u'), 'im' => __('in the footer', 'stats4u'),
            'ende' => __('end of the page', 'stats4u'), 'inhalt' => __('below the content', 'stats4u'),
            'ecke_r' => __('bottom right corner', 'stats4u'), 'ecke_l' => __('bottom left corner', 'stats4u'),
            'aus' => __('block or shortcode only', 'stats4u'),
        ),
        'ausrichtung' => array('left' => __('left', 'stats4u'), 'center' => __('center', 'stats4u'), 'right' => __('right', 'stats4u')),
        'wo' => array('alle' => __('on all pages', 'stats4u'), 'start' => __('only on the front page', 'stats4u'),
                      'einzeln' => __('only on single posts and pages', 'stats4u')),
    );
}

/**
 * Welche Seitenarten den Zaehler automatisch zeigen - dieselbe Regel wie
 * stats4u_auto_aktiv() und stats4u_nach_inhalt(): 'inhalt' nur auf einzelnen
 * Beitraegen und Seiten (eine statische Startseite ist eine), 'aus' nirgends.
 *
 * @return array Seitenart => bool (start, einzeln, archiv).
 */
function stats4u_seitenarten($platz, $wo, $start_ist_seite) {
    $an = array('start' => true, 'einzeln' => true, 'archiv' => true);
    if ($wo === 'start')   { $an = array('start' => true, 'einzeln' => false, 'archiv' => false); }
    if ($wo === 'einzeln') { $an = array('start' => $start_ist_seite, 'einzeln' => true, 'archiv' => false); }
    if ($platz === 'inhalt') { $an['archiv'] = false; $an['start'] = $an['start'] && $start_ist_seite; }
    if ($platz === 'aus') { $an = array('start' => false, 'einzeln' => false, 'archiv' => false); }
    return $an;
}

/**
 * Platzvorschau: eine Skizze der Seite, in der der Zaehler an den gewaehlten
 * Platz gleitet, mit Ausrichtung - darunter, auf welchen Seitenarten er
 * erscheint, und ein Satz als Textfassung. Der Server zeichnet den
 * gespeicherten Stand; admin.js stellt nur data-* um. Feste Markup-Teile,
 * keine Eingabe darin.
 */
function stats4u_platz_vorschau($e) {
    $k      = stats4u_kurztexte();
    $platz  = isset($k['platz'][$e['platz']]) ? $e['platz'] : 'unter';
    $ausr   = stats4u_ausrichtung($e);
    $wo     = isset($k['wo'][$e['wo']]) ? $e['wo'] : 'alle';
    $seite  = get_option('show_on_front') === 'page';
    $arten  = stats4u_seitenarten($platz, $wo, $seite);
    $namen  = array('start' => __('Front page', 'stats4u'), 'einzeln' => __('Posts and pages', 'stats4u'), 'archiv' => __('Archives and blog', 'stats4u'));
    ?>
    <div class="s4u-feld s4u-pv-zeile">
        <span class="s4u-lab"><?php echo esc_html__('Preview', 'stats4u'); ?></span>
        <div>
            <div class="s4u-pv" id="s4u_pv" data-platz="<?php echo esc_attr($platz); ?>" data-ausrichtung="<?php echo esc_attr($ausr); ?>" data-start-seite="<?php echo $seite ? '1' : '0'; ?>" aria-hidden="true">
                <span class="s4u-pv-leiste"><i></i><i></i><i></i></span>
                <span class="s4u-pv-kopf"></span>
                <span class="s4u-pv-text"><i></i><i></i><i></i></span>
                <span class="s4u-pv-fuss"><i></i><i></i></span>
                <span class="s4u-pv-linie"></span>
                <span class="s4u-pv-selbst">[stats4u]</span>
                <span class="s4u-pv-zaehler"><b></b>12 345</span>
            </div>
            <ul class="s4u-pv-arten" id="s4u_pv_arten" aria-label="<?php echo esc_attr__('Where the counter appears automatically', 'stats4u'); ?>">
                <?php foreach ($namen as $art => $name) : ?>
                <li data-art="<?php echo esc_attr($art); ?>" class="<?php echo esc_attr($arten[$art] ? 's4u-an' : 's4u-aus'); ?>"><span class="dashicons <?php echo esc_attr($arten[$art] ? 'dashicons-yes' : 'dashicons-no-alt'); ?>" aria-hidden="true"></span><span class="screen-reader-text s4u-pv-status"><?php echo esc_html($arten[$art] ? __('shown:', 'stats4u') : __('not shown:', 'stats4u')); ?></span> <?php echo esc_html($name); ?></li>
                <?php endforeach; ?>
            </ul>
            <p class="description" id="s4u_pv_text" aria-live="polite"><?php
                echo esc_html(sprintf(
                    /* translators: 1: where the counter is shown, 2: alignment, 3: on which pages */
                    __('Preview: %1$s, %2$s, %3$s.', 'stats4u'),
                    $k['platz'][$platz], $k['ausrichtung'][$ausr], $k['wo'][$wo]
                ));
            ?></p>
        </div>
    </div>
    <?php
}

/**
 * Was beim Besuch passiert, als Ablauf: Seite - (Einwilligung) - Zaehler.
 * Mit Consent-Werkzeug zwei Wege (ja: laedt und zaehlt, nein: nichts), ohne
 * eine Kennung, die das Werkzeug braucht, ein roter Schritt. Der Server zeigt
 * den gespeicherten Stand, admin.js folgt der Auswahl.
 */
function stats4u_consent_fluss($e, $cmp, $fehlt) {
    $art  = $e['consent'] === '' ? 'sofort' : ($fehlt ? 'fehlt' : 'werkzeug');
    $name = ($e['consent'] === 'eigen' || !$cmp) ? __('your consent tool', 'stats4u') : $cmp['name'];
    ?>
    <div class="s4u-feld s4u-fluss-zeile">
        <span class="s4u-lab"><?php echo esc_html__('What happens on a visit', 'stats4u'); ?></span>
        <ol class="s4u-cf" id="s4u_cf" data-art="<?php echo esc_attr($art); ?>">
            <li class="s4u-cf-schritt"><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span><?php echo esc_html__('A visitor opens a page', 'stats4u'); ?></li>
            <li class="s4u-cf-schritt s4u-cf-banner"><span class="dashicons dashicons-shield" aria-hidden="true"></span><span><?php
                echo wp_kses(sprintf(
                    /* translators: %s: name of a consent tool */
                    esc_html__('%s asks for consent', 'stats4u'),
                    '<b class="s4u-cf-name">' . esc_html($name) . '</b>'
                ), array('b' => array('class' => true)));
            ?></span></li>
            <li class="s4u-cf-ende">
                <span class="s4u-cf-weg s4u-cf-ja"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span class="s4u-cf-wenn"><?php echo esc_html__('Accepted:', 'stats4u'); ?></span> <?php echo esc_html__('the counter loads from stats4u.net and counts the visit', 'stats4u'); ?></span>
                <span class="s4u-cf-weg s4u-cf-nein"><span class="dashicons dashicons-dismiss" aria-hidden="true"></span><span class="s4u-cf-wenn"><?php echo esc_html__('Declined:', 'stats4u'); ?></span> <?php echo esc_html__('nothing loads, the visit is not counted', 'stats4u'); ?></span>
                <span class="s4u-cf-weg s4u-cf-stopp"><span class="dashicons dashicons-warning" aria-hidden="true"></span><?php echo esc_html__('The ID for statistics is missing - the counter never loads, not even after consent', 'stats4u'); ?></span>
            </li>
        </ol>
    </div>
    <?php
}

/** Ein Knopf, der den Text des Elements $ziel kopiert (admin.js, data-s4u-kopieren). */
function stats4u_kopierknopf($ziel) {
    echo '<button type="button" class="button button-small" data-s4u-kopieren="' . esc_attr($ziel) . '">'
       . '<span class="dashicons dashicons-admin-page" aria-hidden="true"></span><span class="s4u-kopier-text">'
       . esc_html__('Copy', 'stats4u') . '</span></button>';
}

/** Ein kleines Zeichen je Menuepunkt - festes SVG, nichts von aussen darin. */
function stats4u_menue_bild($teil) {
    $pfade = array(
        'zaehler'  => '<rect x="3" y="8" width="18" height="8" rx="4"/><circle cx="8" cy="12" r="1.6" class="s4u-voll"/>',
        'aussehen' => '<circle cx="12" cy="12" r="8"/><path d="M12 4v16M12 4a8 8 0 0 1 0 16" class="s4u-voll"/>',
        'platz'    => '<rect x="4" y="4" width="16" height="16" rx="2"/><rect x="13" y="14" width="5" height="3" rx="1" class="s4u-voll"/>',
        'consent'  => '<path d="M12 3l7 3v5c0 5-3.5 8-7 10-3.5-2-7-5-7-10V6z"/><path d="M9 12l2 2 4-4"/>',
        'feedback' => '<path d="M4 5h16v11H9l-5 4z"/>',
    );
    return '<svg class="s4u-menue-bild" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . ($pfade[$teil] ?? '') . '</svg>';
}
