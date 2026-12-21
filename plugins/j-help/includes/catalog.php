<?php
/**
 * Katalóg doplnkov Jupiter. Ďalší J-doplnok sa doňho pridá filtrom `jupiter_plugins`:
 *
 *     add_filter( 'jupiter_plugins', function ( $p ) {
 *         $p['j-invoices'] = array( 'name' => 'J-Fakturácia', 'icon' => 'dashicons-media-spreadsheet', 'what' => '…', 'status' => 'stable' );
 *         return $p;
 *     } );
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Stavy vývoja doplnku. */
function jhelp_statuses() {
	return array(
		'stable'  => 'hotový',
		'dev'     => 'vo vývoji',
		'planned' => 'plánovaný',
		'idea'    => 'nápad',
	);
}

/** Všetky doplnky rodiny Jupiter: slug => názov, ikona, popis, stav. */
function jhelp_plugins() {
	$plugins = array(
		'j-help'     => array(
			'name'   => 'J-Pomocník',
			'icon'   => 'dashicons-sos',
			'what'   => 'Táto dokumentácia: prehľad doplnkov Jupiter, návody a plán vývoja. V menu je vždy posledný z doplnkov Jupiter (skupina pod Marketingom).',
			'status' => 'stable',
		),
		'j-invoices' => array(
			'name'   => 'J-Fakturácia',
			'icon'   => 'dashicons-media-spreadsheet',
			'what'   => 'Faktúry, zálohové faktúry a dobropisy z objednávok (PDF s QR kódom PAY by square, e-mail zákazníkovi, Môj účet), ručné faktúry, prijaté faktúry s prílohami a úhradami, dodávatelia, banka Fio s párovaním platieb, pole „Nakupujem ako firma“, export pre účtovníka a do Pohody, prechod z Woo Faktura.',
			'status' => 'dev',
		),
		'j-emails'   => array(
			'name'   => 'J-Pošta',
			'icon'   => 'dashicons-email-alt',
			'what'   => 'Pošta obchodu v administrácii v štýle Gmailu (konverzácie, hviezdičky, Dôležité, aliasy), e-maily webu a e-shopu cez SMTP, šablóny e-mailov a faktúry z externého účtu Google priamo do J-Fakturácie.',
			'status' => 'dev',
		),
		'j-sklad'    => array(
			'name'   => 'J-Sklad',
			'icon'   => 'dashicons-archive',
			'what'   => 'Sklad nad produktmi WooCommerce: príjemky, výdajky, inventúra, kniha pohybov, priemerná nákupná cena a hodnota skladu, akcie a novinky, balíčky, merné jednotky.',
			'status' => 'dev',
		),
	);
	return apply_filters( 'jupiter_plugins', $plugins );
}

/**
 * Plán vývoja Jupitera – etapy v poradí, v akom vznikajú.
 * Stav: done (hotovo), now (prebieha), next (plánované). Nepovinné 'when' = kedy bola etapa hotová.
 */
function jhelp_roadmap() {
	return apply_filters( 'jupiter_roadmap', array(
		// ---------- Hotovo ----------
		array(
			'title'  => 'Základ Jupitera a J-Pomocník',
			'state'  => 'done',
			'when'   => '28. 10. 2026',
			'points' => array(
				'Verejný repozitár na GitHube (licencia GPL-2.0-or-later), automatická kontrola kódu a vydávanie ZIP doplnkov po zlúčení do main.',
				'J-Pomocník: prehľad doplnkov, návody a plán vývoja priamo v administrácii; aktualizácie všetkých doplnkov Jupiter z GitHubu (updates.json).',
				'Doplnky Jupiter majú v menu vlastné miesto hneď pod položkou Marketing.',
			),
		),
		array(
			'title'  => 'J-Fakturácia 0.1 – 0.4 – vydané a prijaté faktúry, prechod z Woo Faktura',
			'state'  => 'done',
			'when'   => '28. 10. 2026',
			'points' => array(
				'Faktúra z objednávky automaticky alebo tlačidlom, ročný číselný rad, variabilný symbol, splatnosť, text pre neplatiteľa DPH.',
				'Prijaté faktúry: dodávateľ, číslo, VS, dátumy, suma, príloha PDF alebo fotka v chránenom priečinku, stav uhradená / po splatnosti.',
				'Nákup na firmu: pole „Nakupujem ako firma“ a IČO, DIČ, IČ DPH v pokladni (aj bloková pokladňa), údaje firmy na faktúre.',
				'Import dokladov z Woo Faktura (faktúry, zálohové faktúry, dobropisy aj s pôvodnými PDF) a režim prechodu – obidva doplnky môžu bežať naraz.',
			),
		),
		array(
			'title'  => 'J-Fakturácia 0.9 – zálohové faktúry, dobropisy, PDF, e-mail, export',
			'state'  => 'done',
			'when'   => '29. 10. 2026',
			'points' => array(
				'Zálohová faktúra automaticky pri platbe prevodom a hneď e-mailom zákazníkovi; dobropisy (najviac do výšky faktúry).',
				'PDF s logom a QR kódom PAY by square, e-mail s PDF v prílohe, stiahnutie v Môj účet → Objednávky a zabezpečeným odkazom.',
				'Box Doklady v objednávke (Vystaviť, Pregenerovať, Poslať e-mailom), hromadné vystavenie faktúr v zozname objednávok.',
				'Postup fakturácie v nastaveniach a predvoľby jedným klikom; číslovanie vlastným radom alebo podľa čísla objednávky.',
				'Export pre účtovníka: tabuľka CSV, ZIP so všetkými PDF a XML na import do Pohody.',
			),
		),
		array(
			'title'  => 'J-Pošta 0.1 – 0.4 – pošta obchodu v administrácii',
			'state'  => 'done',
			'when'   => '29. 10. 2026',
			'points' => array(
				'Schránka IMAP/SMTP v administrácii; e-maily webu a e-shopu cez SMTP schránky s náhradným odoslaním pri zlyhaní.',
				'Jupiter Pošta v štýle Gmailu: konverzácie, hviezdičky, Dôležité, Archív, Odložené, rýchle a hromadné akcie, okno Napísať, aliasy odosielateľa.',
				'Šablóny e-mailov a odosielanie podľa šablóny pre ostatné doplnky, limity a záznam odoslaných.',
			),
		),
		array(
			'title'  => 'J-Objednávky 0.1 – 0.2 – zoznam a číslovanie objednávok',
			'state'  => 'done',
			'when'   => '29. 10. 2026',
			'points' => array(
				'Prehľadný zoznam objednávok nad WooCommerce: stavy s počtami, vyhľadávanie aj podľa čísla, filtre, hromadná zmena stavu.',
				'Vlastné čísla objednávok s prefixom pod zámkom – náhrada doplnku My Order Numbers.',
				'Prepojenie s J-Fakturáciou: stĺpec Doklady, Vystaviť / Pregenerovať, rýchly filter Na fakturáciu.',
			),
		),
		array(
			'title'  => 'J-Sklad 0.1 – 0.3 – príjemky, výdajky, inventúra',
			'state'  => 'done',
			'when'   => '29. 10. 2026',
			'points' => array(
				'Príjemky a výdajky, kniha pohybov zásob (predaj, vrátenie, ručné zmeny), vážená priemerná nákupná cena a hodnota skladu.',
				'Otváracia príjemka zo súčasných zásob, voliteľná evidencia obrázkov produktov (Knižnica médií bez obrázkov e-shopu).',
				'Inventúra: súpis na tlač, čítačka kódov, protokol rozdielov, storno; príjemka s dodávateľom a prijatou faktúrou.',
			),
		),
		array(
			'title'  => 'J-Fakturácia 0.10 – dodávatelia, úhrady a banka Fio',
			'state'  => 'done',
			'when'   => '29. 10. 2026',
			'points' => array(
				'Adresár dodávateľov, úhrady vydaných aj prijatých faktúr, súčty neuhradených.',
				'Banka: pohyby z Fio API (token len na čítanie, zašifrovaný) a automatické párovanie úhrad podľa variabilného symbolu a sumy.',
			),
		),
		array(
			'title'  => 'J-Účtovníctvo 0.1 – 0.6 – podvojné účtovníctvo pre s. r. o.',
			'state'  => 'done',
			'when'   => '29. 10. 2026',
			'points' => array(
				'Sprievodca založením (firma, obdobie, účtový rozvrh podľa rámcovej osnovy, počiatočné stavy aj dodatočne).',
				'Účtovné doklady so stornom, denník, hlavná kniha, obratová predvaha, saldokonto; automatické účtovanie faktúr, banky a skladu.',
				'Účtovná závierka mikro účtovnej jednotky (Úč MÚJ), import z OBERON-u, pokladňa (PD/VD, pokladničná kniha).',
				'Na riešenie: úlohy, otázky pre účtovníka a automatické kontroly; pravidlá pre pohyby v banke; majetok a odpisy, ročná uzávierka.',
			),
		),
		array(
			'title'  => 'J-Pošta 0.5 a J-Notes 0.1 – faktúry z Gmailu, poznámky',
			'state'  => 'done',
			'when'   => '29. 10. 2026',
			'points' => array(
				'Faktúry z externého účtu Google (Gmail API, len čítanie, so súhlasom) priamo do prijatých faktúr J-Fakturácie, suma a VS z PDF.',
				'J-Notes: plány s úlohami a stavom (☐ ◐ ☑), dokumentácia v Markdowne, prehľad „Teraz robím“, denník zmien, súbory .md.',
			),
		),
		array(
			'title'  => 'J-Sklad 0.4 – 0.5 – akcie, novinky a balíčky',
			'state'  => 'done',
			'when'   => '30. 10. 2026',
			'points' => array(
				'Akcie a novinky: hromadné zľavy s dátumom od – do, štítky v obchode, krátke kódy [jsk_akcie] a [jsk_novinky].',
				'Balíčky (zostavy): k produktu sa v košíku automaticky pridajú súčasti za bežnú alebo vlastnú cenu.',
			),
		),
		array(
			'title'  => 'Nové doplnky: J-Doprava, J-Platby, J-Kupóny a hlavný doplnok Jupiter',
			'state'  => 'done',
			'when'   => '31. 10. 2026',
			'points' => array(
				'J-Doprava 0.1 – 0.2: Packeta – výdajné miesta a Z-BOXy s mapou v košíku, doručenie na adresu, podanie zásielok cez API, štítky, e-mail „Objednávka odoslaná“.',
				'J-Platby 0.1: platby kartou cez Stripe Checkout (karta, Apple Pay, Google Pay) v blokovej aj klasickej pokladni, potvrdenie webhookom.',
				'J-Kupóny 0.1: evidencia zľavových kódov, automaticky generovaný kód, hromadné vytvorenie.',
				'Jupiter 0.1: jedna položka Jupiter v menu, nástenka doplnkov s dlaždicami, navigácia a ikona planéty.',
			),
		),
		array(
			'title'  => 'Opravy a príručky všetkých doplnkov',
			'state'  => 'done',
			'when'   => '31. 10. 2026',
			'points' => array(
				'Podrobné príručky v J-Pomocníkovi pre všetky doplnky v poradí ako menu Jupiter.',
				'J-Objednávky 0.3: bloková pokladňa nemíňa čísla, číslo aj pre objednávky z REST API, výdajné miesto a stav zásielky v zozname.',
				'J-Doprava 0.3: oprava dobierky, automatické podanie, spätná zásielka, Slovenská pošta – ePodací hárok, osobný odber.',
				'J-Platby 0.2: odkaz na platbu kartou z objednávky, export CSV, stav webhooku na nástenke.',
				'J-Fakturácia 0.11: bezpečnosť príloh, spoľahlivá banka, upomienky po splatnosti, dobierka uhradená po doručení, dobropis pri zrušení.',
				'J-Kupóny 0.2: doprava zadarmo, série s exportom a tlačou, detail a štatistika; J-Notes 0.2: ochrana pred prepísaním a kôš; J-Sklad 0.6: merné jednotky.',
				'Jupiter 0.2: súhrn Čaká na vás, hľadanie, aktualizácie a príručka na dlaždici.',
			),
		),
		array(
			'title'  => 'J-Účtovníctvo 0.7 – 0.8 – termíny, daň, priznanie a závierka v XML',
			'state'  => 'done',
			'when'   => '31. 10. 2026',
			'points' => array(
				'Kalendár povinností, preddavky na daň, pracovný list DPPO, rozdelenie výsledku hospodárenia, odsúhlasenie banky po mesiacoch, prehľad pre majiteľa.',
				'Daňové priznanie DPPO a účtovná závierka Úč MÚJ ako súbory XML na portál Finančnej správy.',
			),
		),
		array(
			'title'  => 'Spolupráca doplnkov a bezpečnosť',
			'state'  => 'done',
			'when'   => '31. 10. 2026',
			'points' => array(
				'Dobierka ako peniaze na ceste, výplaty Packety a Stripe na zúčtovacie účty, žiadna dvojitá úhrada po storne faktúry.',
				'Vrátenie peňazí kartou k dobropisu, párovanie výdaja v banke s dobropisom; jedna definícia dobierky pre všetky doplnky.',
				'Aktualizácie len z vydaní Jupitera s overením SHA-256 a podpisu Ed25519; odinštalovanie maže tajné údaje.',
			),
		),
		array(
			'title'  => 'J-Fakturácia 0.12 a J-Účtovníctvo 0.9 – DPH § 7a, dobropisy od dodávateľov, služby',
			'state'  => 'done',
			'when'   => '1. 12. 2026',
			'points' => array(
				'DPH podľa § 7a: daň zo služieb od zahraničných dodávateľov a podklady k priznaniu; faktúra so slovenskou DPH od zahraničného dodávateľa.',
				'Peniaze vrátené od dodávateľa sa spárujú s jeho dobropisom; Na spárovanie bez pohybov zaúčtovaných bez faktúry.',
				'Voľba „Účtovať ako službu“ pri produkte (602) a skrytie chyby, ktorá už nie je aktuálna.',
				'J-Pošta 0.5.4: pri pripájaní účtu Google vždy výber účtu; J-Sklad 0.6.2: obrázky e-shopu skryté aj pri premenovanej administrácii.',
			),
		),
		array(
			'title'  => 'Skúška na ostrom e-shope len pre správcu',
			'state'  => 'done',
			'when'   => '17. 12. 2026',
			'points' => array(
				'J-Platby 0.2.2: v testovacom režime platbu kartou vidí len správca; kľúče vložené zo schránky sa očistia od neviditeľných znakov.',
				'J-Doprava 0.3.2: spôsob dopravy Packeta sa dá zapnúť len pre správcu (skúška pred spustením pre zákazníkov).',
			),
		),

		array(
			'title'  => 'E-faktúra – príjem cez digitálneho poštára (J-Fakturácia 0.13 – 0.14)',
			'state'  => 'done',
			'when'   => '19. 12. 2026',
			'points' => array(
				'Pripojenie k poštárovi Verteco (bezplatný príjem, API SAPI-SK): kľúče zašifrované, test spojenia, vyhľadanie príjemcu v sieti Peppol.',
				'Prijaté e-faktúry a dobropisy sa samy zapíšu do Prijatých faktúr: dodávateľ, VS, IBAN, sumy, položky, PDF a originál XML; automaticky každých 30 minút aj okamžite cez webhook.',
				'Ostrá prevádzka pre Aveyona, s. r. o. (Peppol ID 0245:2121039162) pripravená na povinnú e-faktúru od 1. 1. 2027.',
			),
		),

		// ---------- Prebieha ----------
		array(
			'title'  => 'Viac firiem v Jupiteri (s. r. o. a živnosť)',
			'state'  => 'now',
			'points' => array(
				'J-Fakturácia 0.15: prepínač firiem, vlastné údaje dodávateľa, číselné rady, banka a e-faktúra pre každú firmu; doklady v tých istých tabuľkách so stĺpcom firma.',
				'J-Účtovníctvo 0.10 účtuje len doklady svojej firmy (s. r. o.).',
				'Ďalej: živnosť v poštárovi Verteco (príjem e-faktúr), daňová evidencia živnosti (príjmy a výdavky, podklady k DP FO typ B), firma v J-Objednávkach, J-Platbách a J-Pošte.',
			),
		),
		array(
			'title'  => 'Prvé ostré nasadenie Jupitera popri Woo Faktura',
			'state'  => 'now',
			'points' => array(
				'J-Fakturácia v režime prechodu: Woo Faktura vystavuje, Jupiter vedie evidenciu, banku a export; potom prepnutie na J-Fakturáciu (Woo Faktura sa len vypne).',
				'Automatické prenášanie nových dokladov z Woo Faktura do J-Fakturácie (dnes ručne v Nastavenia → Importy údajov).',
				'Packeta (J-Doprava) a platby kartou (J-Platby): nastavenie cien a kľúčov, skúšobná zásielka a platba, spustenie pre zákazníkov.',
				'Číslovanie objednávok cez J-Objednávky namiesto My Order Numbers.',
			),
		),

		// ---------- Plánované ----------
		array(
			'title'  => 'J-Fakturácia – ďalej',
			'state'  => 'next',
			'points' => array(
				'Preplatky a dvojité platby: prehľad a postup vrátenia (dobropis + príkaz na úhradu).',
				'Úhrada prijatých faktúr naraz: neuhradené faktúry podľa splatnosti do súboru pre banku (SEPA XML).',
				'Výplaty zo Stripe a dobierok Packety v prehľade a ich párovanie s pohybom v banke.',
				'Import výpisov iných bánk (Tatra banka, SLSP, VÚB, ČSOB) zo súboru camt.053 / CSV, keď nemáte Fio.',
				'Vyčítanie údajov z PDF prijatej faktúry pomocou umelej inteligencie.',
				'E-faktúra – odosielanie vydaných faktúr cez poštára (pre platiteľov DPH a keď ho bude treba).',
			),
		),
		array(
			'title'  => 'J-Objednávky – vylepšenia zoznamu a číslovania',
			'state'  => 'next',
			'points' => array(
				'Automatický nový rok v čísle objednávky: {RRRR} / {RR} v prefixe, poradie sa 1. januára samo vynuluje.',
				'Rozbalenie riadku: položky, adresa, telefón a poznámka bez otvárania detailu objednávky.',
				'Nezaplatené prevody: filter „čaká na platbu dlhšie ako X dní“ a voliteľné automatické zrušenie po N dňoch.',
				'Export zoznamu do CSV podľa filtra; filter dopravy, triedenie stĺpcov, počet objednávok na stránku.',
				'Rýchly e-mail zákazníkovi z riadku cez J-Poštu.',
			),
		),
		array(
			'title'  => 'J-Sklad – ďalej',
			'state'  => 'next',
			'points' => array(
				'PDF príjemok, výdajok a inventúry.',
				'Import príjemky z CSV a návrh objednávky tovaru podľa minimálnej zásoby a predaja.',
			),
		),
		array(
			'title'  => 'J-Pošta – ďalej',
			'state'  => 'next',
			'points' => array(
				'Šablóny odpovedí v okne Napísať a HTML odpovede.',
				'Mailchimp: synchronizácia zákazníkov so súhlasom, zoznamy a kampane.',
				'Čítanie e-mailových notifikácií banky pre párovanie platieb, keď banka nemá API.',
			),
		),
		array(
			'title'  => 'J-Doprava a J-Platby – ďalej',
			'state'  => 'next',
			'points' => array(
				'Výplaty dobierok od Packety a výplaty zo Stripe v administrácii, párovanie s bankou.',
				'Slovenská pošta cez API (podanie bez súboru, sledovanie zásielok), ďalší prepravcovia.',
				'Upozornenie správcovi e-mailom pri platbe s inou sumou, ako má objednávka.',
			),
		),
		array(
			'title'  => 'J-Účtovníctvo – ďalej',
			'state'  => 'next',
			'points' => array(
				'Formulár DPPO za rok 2026 (DPPOv26) hneď po zverejnení Finančnou správou.',
				'Podiel zaplatenej dane (2 %) a tab. I (kontrolované transakcie) priamo v priznaní.',
				'Mzdy a odvody konateľa (odmena, poistné, daň zo závislej činnosti) a ich účtovanie.',
				'Platiteľ DPH: kontrolný výkaz, priznanie k DPH a súhrnný výkaz.',
				'Cestovné náhrady a vyúčtovanie služobných ciest.',
			),
		),
		array(
			'title'  => 'J-Kupóny, J-Notes a Jupiter – ďalej',
			'state'  => 'next',
			'points' => array(
				'J-Kupóny: odoslanie kódu e-mailom z detailu kupónu, automatický kupón po prvej objednávke, darčekové poukážky s postupne míňanou hodnotou.',
				'J-Notes: história verzií s obnovením, prehľad úloh naprieč poznámkami, odkazy medzi poznámkami [[kľúč]], dlaždica na nástenke.',
				'Jupiter: poradie a skrytie doplnkov na nástenke podľa používateľa, rýchle akcie na dlaždici (Nová faktúra, Nový kupón…).',
			),
		),
	) );
}
