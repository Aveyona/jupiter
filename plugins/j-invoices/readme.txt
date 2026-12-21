=== J-Fakturácia ===
Contributors: aveyona
Tags: woocommerce, faktúry, faktúra, slovensko, jupiter
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.15.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Faktúry pre slovenské e-shopy na WooCommerce. Súčasť rodiny doplnkov Jupiter.

== Popis ==

* Vydané faktúry z objednávok WooCommerce – automaticky (prevod na účet po zaplatení, dobierka a osobný odber po vybavení) alebo tlačidlom v objednávke.
* Ročný číselný rad bez medzier (predvolene RRRRnnn, napr. 2026001), variabilný symbol = číslo faktúry.
* Dátum vystavenia, dodania a splatnosti (predvolene 14 dní), text pre neplatiteľa DPH.
* Údaje dodávateľa a odberateľa sa uložia ako snímka – neskoršia zmena nastavení vystavené faktúry nemení.
* Prehľad faktúr s filtrom, stav vystavená / uhradená / po splatnosti / stornovaná, tlačový náhľad.

* E-faktúra: pripojenie k digitálnemu poštárovi cez SAPI-SK (predvolene Verteco), test spojenia a overenie príjemcu v sieti Peppol.
* Príjem e-faktúr: prijaté e-faktúry a dobropisy sa samy zapíšu do prijatých faktúr (dodávateľ, VS, sumy, položky, PDF a originál XML).

Pripravuje sa: odosielanie faktúr a dobropisov ako e-faktúra (Peppol BIS 3.0).

== Changelog ==

= 0.15.0 =
* Viac firiem v jednom Jupiteri (napr. s. r. o. a živnosť): nová stránka Firmy (pridanie, druh – s. r. o. / živnosť / iná organizácia, vypnutie), prepínač firmy hore na stránkach J-Fakturácie.
* Doklady ostávajú v tých istých tabuľkách – pribudol stĺpec firma s indexmi (firma + druh + dátum; číselný rad je jedinečný v rámci firmy). Doterajšie doklady a pohyby patria firme 1, nič sa nepresúva.
* Každá firma má vlastné údaje dodávateľa, logo, číselné rady, nastavenia e-mailov, bankové účty a pripojenie e-faktúry (jedna adresa webhooku, firmu určí podpis). Adresár dodávateľov je spoločný, súčty v ňom sú za vybranú firmu.
* Objednávky e-shopu fakturuje zvolená firma e-shopu (predvolene firma 1); doklady k jednej objednávke zostávajú v jednej firme. Náhľad, PDF, e-mail a úhrada dokladu sa vždy robia za firmu dokladu.
* Webhook e-faktúry si pri zapnutí sám zistí ID firmy u poskytovateľa (netreba znova testovať spojenie).

= 0.14.0 =
* Príjem e-faktúr: prijaté e-faktúry (Peppol BIS 3.0 – faktúra aj dobropis) sa stiahnu od digitálneho poštára a zapíšu do Prijatých faktúr – číslo, dátumy, splatnosť, VS, IBAN, suma, položky, poznámka; dobropis so zápornou sumou.
* K faktúre sa uloží PDF (originál dodávateľa vložený v XML, inak zobrazenie od poskytovateľa) a originál XML (archív účtovného dokladu); XML sa dá stiahnuť z detailu faktúry.
* Dodávateľ sa spáruje podľa IČO alebo názvu, neznámy sa založí v adresári (IČO, DIČ, IČ DPH, adresa, IBAN, e-mail). Úhrada sa spáruje s bankou podľa VS a sumy ako pri iných prijatých faktúrach.
* Príjem: tlačidlo Prijať e-faktúry teraz, automaticky každých 30 minút a voliteľne okamžite cez webhook (overenie podpisu HMAC, obsah sa vždy načíta cez API). Ten istý doklad sa nezapíše dvakrát; prevzatý doklad sa u poskytovateľa potvrdí.
* Detail prijatej e-faktúry: odosielateľ v sieti Peppol, položky, základ a DPH.

= 0.13.0 =
* Nová stránka J-Fakturácia → E-faktúra: digitálny poštár (Verteco alebo iný poskytovateľ so SAPI-SK), testovacie a ostré prostredie, Client ID a tajný kľúč (uložený zašifrovaný), Peppol ID firmy (navrhne sa z DIČ).
* Tlačidlo Uložiť a otestovať spojenie: prihlásenie SAPI-SK (OAuth2), overenie kľúča, nájdenie firmy u poskytovateľa a jej dohľadateľnosť v sieti Peppol.
* Overenie príjemcu: či firma (DIČ, IČ DPH alebo Peppol ID) prijíma e-faktúry.
* Odinštalovanie zmaže aj tajný kľúč digitálneho poštára.

= 0.12.5 =
* Produkt → Všeobecné: „Účtovať ako službu“ – položka na faktúre je služba (J-Účtovníctvo tržba 602), aj keď produkt nie je virtuálny a posiela sa.

= 0.12.4 =
* Banka: zoznam „Na spárovanie“, počet v menu a e-mail o banke vynechajú pohyby, ktoré J-Účtovníctvo už zaúčtovalo bez faktúry.

= 0.12.3 =
* Banka: príjem (vrátené peniaze od dodávateľa) sa dá spárovať s dobropisom od dodávateľa – prijatou faktúrou so zápornou sumou. Úhrada sa zapíše so zápornou sumou a dobropis bude vyrovnaný.

= 0.12.2 =
* Prijatá faktúra: voľba „Dodávateľ už na faktúre účtoval slovenskú DPH“ – pri registrácii podľa § 7a J-Účtovníctvo z takejto faktúry daň nevypočíta druhý raz.

= 0.12.0 =
* Dobierka sa zapisuje spôsobom „Dobierkou“ (nie „V hotovosti“) – J-Účtovníctvo ju účtuje na peniaze na ceste, nie do pokladne; doterajšie úhrady dobierkou sa opravia.
* Nová faktúra po stornovanej prevezme úhrady z platobnej brány a dobierky – platba sa už nezapíše dvakrát.
* Vrátenie peňazí: dobropis z vrátenia cez Stripe má úhradu kartou; pri ručnom vrátení a napojenej banke čaká dobropis na odchádzajúcu platbu a dá sa s ňou spárovať.
* Položky dobropisu majú druh (tovar, služba) podľa faktúry.
* Token Fio API je v databáze zašifrovaný. Udalosť jinv_document_cancelled pri storne. Odinštalovanie zmaže token; deaktivácia zruší plánovanú úlohu banky.

= 0.11.0 =
* Bezpečnosť: prílohy prijatých faktúr len PDF a obrázky (kontrola obsahu, nie len prípony), ukladajú sa s príponou .jinv a otvárajú len cez administráciu; iný súbor sa nikdy nezobrazí v prehliadači.
* Banka: jeden pohyb sa nedá spárovať dvakrát; platba k už zaplatenej, zrušenej alebo vrátenej objednávke ostane Na spárovanie s upozornením; párovanie porovnáva menu; ručné spárovanie textom bez čísla nenájde náhodný doklad; zmazanie úhrady, prijatej faktúry alebo storno dokladu uvoľní pohyb na spárovanie; pregenerovanie s novým číslom presunie úhrady na nový doklad.
* Banka: upozornenie v administrácii a voliteľný denný e-mail – zlyhané načítanie, dlho nenačítané pohyby, token vyprší / vypršal, nenačítané obdobie (90 dní Fio), platby na spárovanie.
* Číslovanie: počiatočné číslo („pokračovať od“) sa už neuplatní znova v novom roku pri uložení nastavení; pregenerovanie s pôvodným dátumom berie číslo z radu pôvodného roka.
* Zálohová faktúra sa nevystaví, ak objednávka už má faktúru. Prevod odoslaný pred zaplatením = neuhradená faktúra.
* Nové: stav Po splatnosti v zozname a upomienka e-mailom; dobierka uhradená po doručení Packetou; zrušená / vrátená objednávka s faktúrou → dobropis alebo upozornenie; vrátenie peňazí pred vystavením faktúry → dobropis; zostávajúca suma po čiastočnej úhrade v PDF, e-maile a QR kóde (dátum splatnosti v QR nie v minulosti).
* Pohoda XML bez centových rozdielov pri zľavách; desatinné množstvá a jednotka z J-Skladu (h, kg) na faktúre; dobropis s kladným vyrovnávacím riadkom; IČO doplnené nulami (123456 = 00123456); suma „1.234,50“ sa načíta správne; zákazník nesťahuje prevzatý doklad bez originálneho PDF.

= 0.10.2 =
* Kategória prijatej faktúry „Majetok“ (J-Účtovníctvo ju účtuje na 042 – obstaranie dlhodobého majetku).

= 0.10.1 =
* Prijatá faktúra sa dá vytvoriť aj z iného doplnku (J-Emails – faktúry z e-mailu) vrátane PDF; ihneď sa spáruje s platbou v banke podľa VS.

= 0.10.0 =
* Dodávatelia: adresár s IČO, DIČ, IČ DPH, adresou, IBAN, splatnosťou a kategóriou; načítanie firmy z Registra právnických osôb podľa IČO; detail s faktúrami, neuhradenými sumami a príjemkami J-Skladu; dodávatelia z doterajších prijatých faktúr sa preniesli automaticky.
* Prijaté faktúry: výber dodávateľa našepkávačom (predvyplní údaje a splatnosť), IBAN na úhradu, filtre Neuhradené / Po splatnosti / Uhradené, karta Splatné do 7 dní, prepojenie s príjemkou J-Skladu (vytvorenie príjemky z faktúry aj faktúry z príjemky).
* Banka: pripojenie účtu vo Fio banke cez API (token Sledovanie účtu), automatické načítanie pohybov každých 30 minút, párovanie úhrad podľa VS na vydané, zálohové aj prijaté faktúry a objednávky, zoznam Na spárovanie s návrhmi, voliteľne objednávka zaplatená po prijatí platby, upozornenie na vypršanie tokenu.
* Úhrady dokladov: viac úhrad k faktúre (čiastočné platby), dátum a spôsob úhrady; stav Uhradená podľa súčtu úhrad – pre prijaté aj vydané faktúry. Základ pre banku a pokladňu.

= 0.9.5 =
* Postup fakturácie v Nastaveniach: manuálny/automatický režim, stav „vybavená“ (napr. Vybavené a odoslané), ostrá faktúra pri prevode po zaplatení alebo pri vybavení, Pregenerovať faktúru (nové alebo pôvodné číslo, dnešný alebo pôvodný dátum), pokračovanie číselného radu od zadaného čísla; návod v J-Pomocníkovi.

= 0.9.4 =
* Dobropisy najviac do výšky faktúry, doklad sa bez zámku nevystaví, kompatibilita s HPOS, sumy v CSV ako čísla, ochrana vydaných dokladov.

= 0.9.3 =
* Ochrana pred dvojitými dokladmi: doklad, ktorý vystavila Woo Faktura po poslednom importe, sa prevezme (nevystaví sa druhý); zámok na objednávku proti súbežnému vystaveniu; po neúspešnom zápise sa použije už vystavený doklad.
* Chyba pri tvorbe dokladu, PDF alebo e-mailu nikdy nezablokuje objednávku ani pokladňu – zapíše sa do denníka WooCommerce (zdroj j-invoices) a do poznámky objednávky. E-maily s dokladmi sa posielajú na pozadí (Action Scheduler).
* Režim prechodu: kým beží Woo Faktura, J-Fakturácia nemení stavy dokladov ani IČO v adresách a hromadné vystavenie je vypnuté; spoľahlivejšie rozpoznanie Woo Faktury.
* Hromadné vystavenie faktúr: preskočí zrušené, nezaplatené a vrátené objednávky a neposiela e-maily.
* Dobierka: faktúra po vybavení je neuhradená (platí sa pri prevzatí), bez QR kódu, s textom „Úhrada dobierkou pri prevzatí zásielky“; nezobrazuje sa ako po splatnosti.
* Variabilný symbol = číslo objednávky (aj pri vlastnom číselnom rade a pri dokladoch s príponou -2).
* Vlastný rad: bez preskočených čísel pri súbežnom vystavení.
* Zálohová faktúra: „Objednávka zo dňa“ je dátum objednávky.
* Import z Woo Faktura: dobropisy s položkami z vrátení (záporné), skutočný dátum úhrady, upozornenie, ak k objednávke už je doklad J-Fakturácie.
* Export: doklady z Woo Faktura predvolene nezahrnuté; CSV chránené pred vzorcami v Exceli.

= 0.9.2 =
* Nákup na firmu aj v blokovej pokladni (WooCommerce Checkout block): „Nakupujem na firmu“, názov firmy, IČO, DIČ, IČ DPH – polia sa zobrazia po zaškrtnutí a uložia sa do fakturačných údajov objednávky.

= 0.9.1 =
* IBAN, BIC a banka: ak nie sú vyplnené v nastaveniach, použije sa prvý účet z WooCommerce → Platby → Priamy bankový prevod.

= 0.9.0 =
* Druhy dokladov: faktúra, zálohová faktúra, dobropis (z vrátenia peňazí vo WooCommerce alebo ručne). Box Doklady v objednávke so všetkými dokladmi a tlačidlami.
* Číslovanie: číslo dokladu = číslo objednávky (ako Woo Faktura; ďalší doklad toho istého druhu s príponou -2) alebo vlastný ročný rad pre každý druh (2026001, ZF2026001, D2026001). Sprievodca importom môže nastaviť číslovanie ako Woo Faktura.
* Automatika: prevod na účet – zálohová faktúra pri objednávke (Čaká na platbu), faktúra po zaplatení; ostatné platby – faktúra po vybavení; zrušená objednávka stornuje zálohovú faktúru; voliteľne dobropis pri vrátení peňazí. Hromadné vystavenie faktúr v zozname objednávok. Kým beží Woo Faktura, automatika aj automatické e-maily sú vypnuté.
* PDF dokladu (tFPDF, písmo DejaVu) s QR kódom PAY by square 1.2.0 (s názvom príjemcu), pečiatka Uhradené / Vrátené / Stornovaný doklad. Tlačidlá Otvoriť PDF a Stiahnuť PDF.
* E-maily: doklad s PDF zákazníkovi cez poštu WooCommerce – automaticky podľa nastavení (zálohová faktúra s platobnými údajmi, faktúra, dobropis) alebo tlačidlom Poslať e-mailom; dátum odoslania v detaile.
* Môj účet: zákazník si stiahne doklady k vlastnej objednávke (aj prevzaté z Woo Faktura) – v zozname objednávok aj v detaile.
* Export pre účtovníka: CSV (Excel), XML pre Pohodu (vydané faktúry, zálohové faktúry, dobropisy) a ZIP so všetkými PDF za obdobie.
* Nastavenia: nová záložka E-maily a Môj účet; výberové polia.

= 0.4.2 =
* Prevzatý doklad z Woo Faktura sa v detaile zobrazí ako pôvodné PDF (platný doklad s dodávateľom, ktorý bol v čase vystavenia); náhľad z údajov objednávky len ak PDF chýba.
* Sprievodca importom: tlačidlo „Pokračovať“ sa ukáže až po dokončení behu.

= 0.4.1 =
* Režim prechodu: kým beží Woo Faktura, J-Fakturácia nevystavuje faktúry automaticky (žiadne dvojité doklady); upozornenie vo Vydaných faktúrach.
* Automatika rozpozná dobierku aj cez ďalšie brány (napr. jetpack_custom_gateway) – faktúra až po vybavení.

= 0.4.0 =
* Nastavenia rozdelené do záložiek: Dodávateľ, Doklady a číslovanie, Nákup na firmu, Importy údajov. Uloženie mení len údaje otvorenej záložky.
* Importy údajov: sprievodca prevzatím faktúr, zálohových faktúr a dobropisov z doplnku Woo Faktura (zistenie, prevzatie IČO/DIČ/splatnosti, skúšobný beh bez zápisu, import po dávkach s priebehom). Opakované spustenie doplní len nové doklady.
* Prevzaté doklady majú pôvodné číslo a dátumy a tlačidlo Pôvodné PDF (Woo Faktura); vlastný číselný rad J-Fakturácie nimi nie je ovplyvnený.
* Vydané faktúry: výber druhu dokladu (faktúry / zálohové faktúry / dobropisy), zoradenie podľa dátumu vystavenia.
* Databáza v2 (stĺpce source a file) – aktualizuje sa automaticky.

= 0.3.0 =
* Nákup na firmu: v pokladni „Nakupujem na firmu“ + IČO, DIČ, IČ DPH (zobrazia sa po zaškrtnutí, kontrola tvaru IČO a IČ DPH), aj v Môj účet → Adresy, v detaile objednávky a v profile zákazníka; firemné údaje v adrese v e-mailoch. Ak beží Woo Faktura, polia sa nepridávajú.
* Dobierka na faktúre: pri platbe na dobierku sa poplatok z objednávky uvedie ako položka „Dobierka“ (názov nastaviteľný); ak poplatok chýba, pridá sa položka s cenou 0 €.

= 0.2.2 =
* IČO, DIČ a IČ DPH sa načítajú aj z polí doplnku Woo Faktura (billing_company_wi_id, _wi_tax, _wi_vat).

= 0.2.1 =
* Vydané faktúry, Prijaté faktúry a Nastavenia sú samostatné stránky v menu (bez záložiek).

= 0.2.0 =
* Prijaté faktúry: evidencia s prílohou (PDF/fotka), splatnosť, úhrady, súčet neuhradených.
* Doplnok premenovaný na J-Fakturácia.

= 0.1.1 =
* Návody v J-Pomocník (druhy dokladov, kedy vzniká faktúra, box v objednávke, číslovanie, pre zákazníka, nákup na firmu, Pohoda, prechod z Woo Faktura).

= 0.1.0 =
* Prvá verzia: vydané faktúry z objednávok, číselný rad, prehľad, náhľad, nastavenia dodávateľa.
