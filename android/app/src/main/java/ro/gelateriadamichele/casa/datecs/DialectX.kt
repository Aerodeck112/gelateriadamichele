package ro.gelateriadamichele.casa.datecs

import ro.gelateriadamichele.casa.nucleu.Bani
import ro.gelateriadamichele.casa.nucleu.Transliterare

/**
 * Dialectul seriei Datecs „X” (FMP-350X, FP-700X, WP-500X, DP-25X, DP-150X), scris strict după
 * manualul programatorului al producătorului. Parametrii sunt terminați cu TAB, iar orice
 * răspuns începe cu „cod de eroare TAB”.
 *
 * ATENȚIE: manualul descrie firmware-ul bulgăresc. Firmware-ul românesc al DP-25 poate avea
 * alți parametri (operator/parolă, coduri de TVA și de plată, câmpuri suplimentare). Tot ce
 * ar putea diferi este aici, nu în restul aplicației.
 */
class DialectX : DialectDatecs {
    override val nume = "Datecs seria X (manual v2.00)"

    private val t = "\t"

    override fun verificaConfig(cfg: ConfigOperator): String? = when {
        cfg.codOperator.toIntOrNull() !in 1..30 ->
            "Codul operatorului trebuie să fie un număr între 1 și 30. Completați-l în Setări."
        !Regex("""\d{1,8}""").matches(cfg.parolaOperator) ->
            "Parola operatorului de pe casa de marcat nu este completată. Introduceți-o în Setări."
        cfg.numarCasa.toIntOrNull() !in 1..99999 ->
            "Numărul casei trebuie să fie între 1 și 99999. Completați-l în Setări."
        else -> null
    }

    // 48: {OpCode}<SEP>{OpPwd}<SEP>{TillNmb}<SEP>{Invoice}<SEP> — Invoice gol = bon fiscal simplu.
    override fun deschideBonFiscal(cfg: ConfigOperator) =
        Comanda(48, cfg.codOperator + t + cfg.parolaOperator + t + cfg.numarCasa + t + t, sensibil = true)

    // 49: {PluName}<SEP>{TaxCd}<SEP>{Price}<SEP>{Quantity}<SEP>{DiscountType}<SEP>{DiscountValue}<SEP>{Department}<SEP>
    override fun vanzare(cfg: ConfigOperator, denumire: String, grupaTva: String, pretBani: Long, cantitateMiimi: Long): Comanda {
        val taxa = cfg.grupeTva[grupaTva.uppercase()]
            ?: throw IllegalArgumentException("Grupa de TVA „$grupaTva” nu are un cod stabilit în Setări.")
        val nume = Transliterare.inAscii(denumire, cfg.lungimeDenumire).ifEmpty { "Produs" }
        return Comanda(
            49,
            nume + t + taxa + t + Bani.formatPret(pretBani) + t + Bani.formatCantitate(cantitateMiimi) + t + t + t + "0" + t,
        )
    }

    // 51: {Print}<SEP>{Display}<SEP>{DiscountType}<SEP>{DiscountValue}<SEP>
    override fun subtotal() = Comanda(51, "0" + t + "0" + t + t + t)

    // 53: {PaidMode}<SEP>{Amount}<SEP>{Type}<SEP> — Type se folosește doar cu pinpad conectat.
    override fun plata(cfg: ConfigOperator, codPlata: String, sumaBani: Long): Comanda {
        val mod = cfg.coduriPlata[codPlata]
            ?: throw IllegalArgumentException("Modul de plată „$codPlata” nu are un cod stabilit în Setări.")
        return Comanda(53, mod + t + Bani.formatPret(sumaBani) + t + t)
    }

    override fun inchideBonFiscal() = Comanda(56)
    override fun anuleazaBonFiscal() = Comanda(60)
    override fun stareTranzactie() = Comanda(76)
    override fun citesteStare() = Comanda(74)
    override fun diagnostic() = Comanda(90, "1$t")
    override fun deschideBonNefiscal() = Comanda(38)

    // 42: {Text}<SEP>{Bold}<SEP>{Italic}<SEP>{Hght}<SEP>{Underline}<SEP>{alignment}<SEP>
    override fun textNefiscal(text: String) =
        Comanda(42, Transliterare.inAscii(text, 40) + t + t + t + t + t + t)

    override fun inchideBonNefiscal() = Comanda(39)

    // 69: {ReportType}<SEP>
    override fun raport(tip: TipRaport) = Comanda(69, (if (tip == TipRaport.Z) "Z" else "X") + t)

    // 64: {Type}<SEP> — 0 = rulaj pe grupe de TVA la ultima înregistrare fiscală.
    override fun ultimulRaportZ() = Comanda(64, "0$t")

    // 110: {Type}<SEP> — 0 = plăți (vânzări): {Pay1}…{Pay6}<SEP>{ForeignPay}; 2 = {Num}<SEP>{Sum}.
    override fun platiZilnice() = Comanda(110, "0$t")
    override fun bonuriZilnice() = Comanda(110, "2$t")

    // Pay1…Pay6 corespund modurilor de plată '0'…'5' de la comanda 53.
    override fun rezultatPlatiZilnice(campuri: List<String>): Map<String, Long> {
        val rezultat = LinkedHashMap<String, Long>()
        for (i in 0 until 6) {
            val text = campuri.getOrNull(i)?.trim().orEmpty()
            if (text.isNotEmpty()) rezultat[i.toString()] = Bani.parseazaDispozitiv(text)
        }
        return rezultat
    }

    override fun rezultatBonuriZilnice(campuri: List<String>): Int =
        camp(campuri, 0, "numărul de bonuri").trim().toIntOrNull() ?: throw RaspunsNeinteles("Număr de bonuri invalid")

    override fun citesteDataOra() = Comanda(62)

    // 70: {Type}<SEP>{Amount}<SEP> — 0 = intrare, 1 = ieșire de numerar.
    override fun numerar(sumaBani: Long) =
        Comanda(70, (if (sumaBani >= 0) "0" else "1") + t + Bani.formatPret(Math.abs(sumaBani)) + t)

    // 70 → {CashSum}<SEP>{CashIn}<SEP>{CashOut}<SEP>
    override fun rezultatNumerar(campuri: List<String>) = RezultatNumerar(
        inSertarBani = Bani.parseazaDispozitiv(camp(campuri, 0, "numerarul din sertar")),
        intrariBani = Bani.parseazaDispozitiv(camp(campuri, 1, "totalul intrărilor")),
        iesiriBani = Bani.parseazaDispozitiv(camp(campuri, 2, "totalul ieșirilor")),
    )

    override fun numarBon(campuri: List<String>): Long? = campuri.getOrNull(0)?.trim()?.toLongOrNull()

    // 51 → {SlipNumber}<SEP>{Subtotal}<SEP>{TaxA}…
    override fun subtotalBani(campuri: List<String>): Long = Bani.parseazaDispozitiv(camp(campuri, 1, "subtotal"))

    // 53 → {Status}<SEP>{Amount}<SEP>: 'D' = mai este de plată, 'R' = achitat, Amount = restul.
    override fun rezultatPlata(campuri: List<String>): RezultatPlata {
        val stare = camp(campuri, 0, "starea plății").trim()
        val suma = Bani.parseazaDispozitiv(camp(campuri, 1, "suma plății"))
        return when (stare) {
            "D" -> RezultatPlata(restDePlataBani = suma, restClientBani = 0)
            "R" -> RezultatPlata(restDePlataBani = 0, restClientBani = suma)
            else -> throw RaspunsNeinteles("Stare de plată necunoscută: „$stare”")
        }
    }

    // 76 → {IsOpen}<SEP>{Number}<SEP>{Items}<SEP>{Amount}<SEP>{Payed}<SEP>
    override fun stareTranzactie(campuri: List<String>) = StareTranzactie(
        deschis = camp(campuri, 0, "IsOpen").trim() != "0",
        numar = camp(campuri, 1, "numărul bonului").trim().toLongOrNull()
            ?: throw RaspunsNeinteles("Număr de bon invalid în răspunsul 76"),
        articole = campuri.getOrNull(2)?.trim()?.toIntOrNull() ?: 0,
        sumaBani = Bani.parseazaDispozitiv(camp(campuri, 3, "suma bonului")),
        platitBani = Bani.parseazaDispozitiv(camp(campuri, 4, "suma plătită")),
    )

    // 90 → {Name}<SEP>{FwRev}<SEP>{FwDate}<SEP>{FwTime}<SEP>{Checksum}<SEP>{Sw}<SEP>{SerialNumber}<SEP>{FMNumber}<SEP>
    override fun infoDispozitiv(campuri: List<String>) = InfoDispozitiv(
        nume = campuri.getOrElse(0) { "" }.trim(),
        firmware = listOf(1, 2, 3).mapNotNull { campuri.getOrNull(it)?.trim() }.filter { it.isNotEmpty() }.joinToString(" "),
        serie = campuri.getOrElse(6) { "" }.trim(),
        memorieFiscala = campuri.getOrElse(7) { "" }.trim(),
    )

    // 69 → {nRep}<SEP>{TotA}…{TotH}<SEP>{StorA}…{StorH}<SEP>
    override fun rezultatRaport(campuri: List<String>): RezultatRaport {
        val numar = camp(campuri, 0, "numărul raportului").trim().toIntOrNull()
            ?: throw RaspunsNeinteles("Număr de raport invalid")
        return RezultatRaport(numar, grupe(campuri, 1), grupe(campuri, 9))
    }

    // 64 → {nRep}<SEP>{SumA}…{SumH}<SEP>{Date}<SEP>
    override fun rezultatUltimulZ(campuri: List<String>): RezultatRaport {
        val numar = camp(campuri, 0, "numărul raportului").trim().toIntOrNull()
            ?: throw RaspunsNeinteles("Număr de raport invalid")
        return RezultatRaport(numar, grupe(campuri, 1), emptyMap())
    }

    private fun grupe(campuri: List<String>, deLa: Int): Map<String, Long> {
        val rezultat = LinkedHashMap<String, Long>()
        for (i in 0 until 8) {
            val text = campuri.getOrNull(deLa + i)?.trim().orEmpty()
            if (text.isEmpty()) continue
            rezultat[('A' + i).toString()] = Bani.parseazaDispozitiv(text)
        }
        return rezultat
    }

    private fun camp(campuri: List<String>, index: Int, ce: String): String =
        campuri.getOrNull(index) ?: throw RaspunsNeinteles("Lipsește „$ce” din răspunsul casei de marcat")

    override fun decodeazaStare(octeti: ByteArray): StareImprimanta {
        fun bit(octet: Int, bit: Int) =
            octet < octeti.size && ((octeti[octet].toInt() shr bit) and 1) == 1
        return StareImprimanta(
            octeti = octeti.copyOf(),
            capacDeschis = bit(0, 6),
            defectImprimare = bit(0, 4),
            ceasNesincronizat = bit(0, 2),
            comandaInvalida = bit(0, 1),
            eroareSintaxa = bit(0, 0),
            peste24Ore = bit(1, 2),
            comandaNepermisa = bit(1, 1),
            depasire = bit(1, 0),
            bonNefiscalDeschis = bit(2, 5),
            jurnalAproapePlin = bit(2, 4),
            bonFiscalDeschis = bit(2, 3),
            jurnalPlin = bit(2, 2),
            hartiePeTerminate = bit(2, 1),
            faraHartie = bit(2, 0),
            memorieFiscalaDefecta = bit(4, 6) || bit(4, 0),
            memorieFiscalaPlina = bit(4, 4),
            memorieFiscalaAproapePlina = bit(4, 3),
            fiscalizat = bit(5, 3),
        )
    }

    override fun mesajEroare(cod: Int): String = MESAJE[cod] ?: when (cod) {
        in -100199..-100100, -100505 -> "Eroare la memoria fiscală. Chemați tehnicianul de service."
        in -100499..-100400 -> "Eroare la mecanismul de tipărire."
        in -105099..-105000 -> "Eroare la jurnalul electronic. Chemați tehnicianul de service."
        in -104099..-104000 -> "Operațiunea cere intervenția tehnicianului de service."
        in -110299..-110200, in -110899..-110700 -> "Eroare de comunicare a casei de marcat cu serverul fiscal."
        in -111599..-111500 -> "Eroare la terminalul de plată (pinpad) legat de casa de marcat."
        in -111999..-111000 -> "Casa de marcat a refuzat operațiunea de vânzare."
        else -> "Casa de marcat a raportat o eroare."
    }

    private companion object {
        val MESAJE: Map<Int, String> = mapOf(
            -100001 to "Eroare internă de citire/scriere în casa de marcat.",
            -100002 to "Casa de marcat a primit o comandă cu sumă de control greșită.",
            -100008 to "Casa de marcat nu este pregătită. Încercați din nou.",
            -100009 to "Nimic de tipărit.",
            -100114 to "Memoria fiscală este plină. Chemați tehnicianul de service.",
            -100116 to "Memoria fiscală este blocată. Chemați tehnicianul de service.",
            -100403 to "Casa de marcat nu mai are hârtie. Puneți o rolă nouă.",
            -100404 to "Capacul imprimantei este deschis.",
            -100405 to "Hârtia este pe terminate.",
            -100506 to "Bateria internă a casei de marcat lipsește sau este descărcată.",
            -100508 to "Eroare la ceasul casei de marcat.",
            -101003 to "Casa de marcat a respins operațiunea.",
            -101006 to "Operațiunea nu se poate executa acum.",
            -101009 to "Operațiunea a fost anulată.",
            -102000 to "Bateria casei de marcat este descărcată. Puneți-o la încărcat.",
            -102001 to "Bateria casei de marcat este aproape descărcată.",
            -102002 to "Parola operatorului este greșită. Verificați codul și parola operatorului în Setări.",
            -102009 to "Cotele de TVA nu sunt programate în casa de marcat.",
            -102017 to "Codul fiscal nu este programat în casa de marcat.",
            -102019 to "Data și ora casei de marcat sunt înaintea ultimului Raport Z.",
            -104000 to "Trebuie scos mai întâi Raportul Z.",
            -104001 to "Operațiunea cere jumperul de service. Chemați tehnicianul.",
            -104002 to "Operațiunea cere parola de service. Chemați tehnicianul.",
            -104003 to "Operațiunea este interzisă.",
            -104004 to "Casa de marcat cere intervenția tehnicianului de service.",
            -105009 to "Jurnalul electronic este aproape plin.",
            -105010 to "Jurnalul electronic este plin. Chemați tehnicianul de service.",
            -110104 to "Casa de marcat nu este fiscalizată.",
            -110107 to "Data reviziei de service a trecut. Chemați tehnicianul.",
            -110108 to "Ziua fiscală este deschisă.",
            -110109 to "Ziua fiscală este închisă.",
            -110226 to "Casa de marcat este blocată: au trecut 24 de ore. Scoateți Raportul Z.",
            -110811 to "Au trecut mai mult de 24 de ore de la deschiderea zilei. Scoateți Raportul Z.",
            -111002 to "Casa de marcat nu a înțeles parametrii comenzii.",
            -111003 to "Operațiunea nu se poate face acum pe casa de marcat.",
            -111005 to "Grupa de TVA a produsului este interzisă pe casa de marcat. Verificați codurile de TVA în Setări.",
            -111011 to "Depășire a totalului pe produs.",
            -111013 to "Depășire a totalurilor zilnice. Scoateți Raportul Z.",
            -111014 to "Totalul bonului este prea mare.",
            -111015 to "Un bon este deja deschis pe casa de marcat.",
            -111016 to "Nu este niciun bon deschis pe casa de marcat.",
            -111017 to "Nu sunt destui bani în sertar pentru această operațiune.",
            -111018 to "Plata a început deja pe acest bon; nu se mai pot adăuga produse și bonul nu se mai poate anula.",
            -111019 to "Bonul are prea multe produse.",
            -111024 to "Au trecut 24 de ore de la deschiderea zilei. Scoateți Raportul Z.",
            -111030 to "Preț × cantitate dă zero.",
            -111033 to "Prețul este prea mare.",
            -111034 to "Prețul nu este valid.",
            -111046 to "Un bon nefiscal este deschis pe casa de marcat.",
            -111047 to "Un bon fiscal este deschis pe casa de marcat.",
            -111050 to "Plata nu a fost începută.",
            -111052 to "S-a atins limita de valoare pentru un bon.",
            -111061 to "Acest mod de plată este interzis pe casa de marcat. Verificați codurile de plată în Setări.",
            -111063 to "Suma introdusă este mai mare decât suma bonului.",
            -111064 to "Suma plătită este mai mică decât suma bonului.",
            -111068 to "Suma de plată nu a fost introdusă.",
            -111072 to "Casa de marcat nu permite mai multe cote de TVA pe același bon.",
            -111076 to "Operatorul nu este autentificat pe casa de marcat.",
            -111077 to "Data bonului este înaintea ultimei date din memoria fiscală. Verificați ceasul casei de marcat.",
        )
    }
}

/** Aparatul a răspuns, dar răspunsul nu are forma așteptată (posibil alt dialect de firmware). */
class RaspunsNeinteles(mesaj: String) : Exception(mesaj)
