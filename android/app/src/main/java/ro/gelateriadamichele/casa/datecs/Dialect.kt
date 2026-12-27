package ro.gelateriadamichele.casa.datecs

/**
 * Setările operatorului pe casa de marcat. Toate vin din ecranul de Setări; nimic nu este
 * fixat în cod (în special parola, care este goală până o introduce operatorul).
 */
data class ConfigOperator(
    val codOperator: String = "1",
    val parolaOperator: String = "",
    val numarCasa: String = "1",
    /** Grupa de TVA din catalog ("A".."H") → codul de taxă trimis aparatului. */
    val grupeTva: Map<String, String> = GRUPE_TVA_IMPLICITE,
    /** Codul de plată al serverului ("numerar", "card") → modul de plată al aparatului. */
    val coduriPlata: Map<String, String> = CODURI_PLATA_IMPLICITE,
    /** Lungimea maximă a denumirii produsului pe bon. */
    val lungimeDenumire: Int = 36,
) {
    companion object {
        /** Conform manualului seriei X: '1' = grupa A … '8' = grupa H. */
        val GRUPE_TVA_IMPLICITE: Map<String, String> =
            ("ABCDEFGH").mapIndexed { i, c -> c.toString() to (i + 1).toString() }.toMap()

        /** Conform manualului seriei X: '0' = numerar, '1' = card de credit. */
        val CODURI_PLATA_IMPLICITE: Map<String, String> = mapOf("numerar" to "0", "card" to "1")
    }
}

/** O comandă gata de trimis. [sensibil] = datele (ex. parola) nu se scriu în jurnalul hex. */
data class Comanda(val cod: Int, val date: String = "", val sensibil: Boolean = false)

/** Starea aparatului, decodată din cei 8 octeți de stare. */
data class StareImprimanta(
    val octeti: ByteArray,
    val faraHartie: Boolean = false,
    val hartiePeTerminate: Boolean = false,
    val capacDeschis: Boolean = false,
    val defectImprimare: Boolean = false,
    val bonFiscalDeschis: Boolean = false,
    val bonNefiscalDeschis: Boolean = false,
    val peste24Ore: Boolean = false,
    val comandaNepermisa: Boolean = false,
    val comandaInvalida: Boolean = false,
    val eroareSintaxa: Boolean = false,
    val depasire: Boolean = false,
    val ceasNesincronizat: Boolean = false,
    val jurnalAproapePlin: Boolean = false,
    val jurnalPlin: Boolean = false,
    val memorieFiscalaPlina: Boolean = false,
    val memorieFiscalaAproapePlina: Boolean = false,
    val memorieFiscalaDefecta: Boolean = false,
    val fiscalizat: Boolean = true,
) {
    /** Probleme care împiedică emiterea unui bon. */
    val blocante: List<String>
        get() = buildList {
            if (faraHartie) add("Casa de marcat nu mai are hârtie. Puneți o rolă nouă.")
            if (capacDeschis) add("Capacul imprimantei este deschis.")
            if (defectImprimare) add("Mecanismul de tipărire are o defecțiune.")
            if (peste24Ore) add("Au trecut 24 de ore de la deschiderea zilei. Scoateți Raportul Z.")
            if (jurnalPlin) add("Jurnalul electronic este plin. Chemați tehnicianul de service.")
            if (memorieFiscalaPlina) add("Memoria fiscală este plină. Chemați tehnicianul de service.")
            if (memorieFiscalaDefecta) add("Memoria fiscală lipsește sau este defectă. Chemați tehnicianul de service.")
            if (!fiscalizat) add("Casa de marcat nu este fiscalizată.")
        }

    /** Avertismente care nu blochează vânzarea. */
    val avertismente: List<String>
        get() = buildList {
            if (hartiePeTerminate) add("Hârtia este pe terminate.")
            if (jurnalAproapePlin) add("Jurnalul electronic este aproape plin.")
            if (memorieFiscalaAproapePlina) add("Memoria fiscală mai are loc pentru mai puțin de 60 de rapoarte.")
            if (ceasNesincronizat) add("Ceasul casei de marcat nu este sincronizat.")
            if (bonFiscalDeschis) add("Un bon fiscal este deschis.")
            if (bonNefiscalDeschis) add("Un bon nefiscal este deschis.")
        }

    /** Erori legate de ultima comandă (când aparatul răspunde fără date). */
    val eroriComanda: List<String>
        get() = buildList {
            if (comandaInvalida) add("Casa de marcat nu cunoaște comanda.")
            if (eroareSintaxa) add("Casa de marcat nu a înțeles parametrii comenzii.")
            if (comandaNepermisa) add("Comanda nu este permisă în starea actuală a casei de marcat.")
            if (depasire) add("Depășire de sumă la executarea comenzii.")
        }

    val rezumat: String
        get() = (blocante + avertismente + eroriComanda).ifEmpty { listOf("Pregătită") }.joinToString(" ")

    override fun equals(other: Any?) = other is StareImprimanta && octeti.contentEquals(other.octeti)
    override fun hashCode() = octeti.contentHashCode()
}

data class InfoDispozitiv(val nume: String, val firmware: String, val serie: String, val memorieFiscala: String)

/** Răspunsul la „starea tranzacției fiscale” (bonul curent sau ultimul bon). */
data class StareTranzactie(
    val deschis: Boolean,
    val numar: Long,
    val articole: Int,
    val sumaBani: Long,
    val platitBani: Long,
)

/** Rezultatul unei plăți: rest de plată (mai e de încasat) sau rest de dat clientului. */
data class RezultatPlata(val restDePlataBani: Long, val restClientBani: Long) {
    val achitatComplet: Boolean get() = restDePlataBani == 0L
}

data class RezultatRaport(
    val numar: Int,
    /** Totaluri pe grupe de TVA ("A".."H"), în bani. */
    val peGrupe: Map<String, Long>,
    val stornoPeGrupe: Map<String, Long>,
) {
    val totalBani: Long get() = peGrupe.values.sum()
}

enum class TipRaport { X, Z }

/** Răspunsul la intrarea/ieșirea de numerar: numerarul din sertar și totalurile zilei. */
data class RezultatNumerar(val inSertarBani: Long, val intrariBani: Long, val iesiriBani: Long)

/**
 * Tot ce depinde de firmware: parametrii comenzilor, forma răspunsurilor, octeții de stare
 * și codurile de eroare. Încadrarea cadrelor NU ține de dialect (vezi [Cadru]).
 *
 * Există o singură implementare, [DialectX], scrisă strict după manualul seriei „X”.
 * Dacă firmware-ul românesc al DP-25 diferă, se adaugă aici o a doua implementare.
 */
interface DialectDatecs {
    val nume: String

    /** Motivul pentru care nu se poate emite cu această configurare, sau null dacă e în regulă. */
    fun verificaConfig(cfg: ConfigOperator): String?

    fun deschideBonFiscal(cfg: ConfigOperator): Comanda
    fun vanzare(cfg: ConfigOperator, denumire: String, grupaTva: String, pretBani: Long, cantitateMiimi: Long): Comanda
    fun subtotal(): Comanda
    fun plata(cfg: ConfigOperator, codPlata: String, sumaBani: Long): Comanda
    fun inchideBonFiscal(): Comanda
    fun anuleazaBonFiscal(): Comanda
    fun stareTranzactie(): Comanda
    fun citesteStare(): Comanda
    fun diagnostic(): Comanda
    fun deschideBonNefiscal(): Comanda
    fun textNefiscal(text: String): Comanda
    fun inchideBonNefiscal(): Comanda
    fun raport(tip: TipRaport): Comanda
    fun ultimulRaportZ(): Comanda
    /** Încasările zilei pe moduri de plată (înainte de Raportul Z). */
    fun platiZilnice(): Comanda
    /** Numărul de bonuri (clienți) al zilei. */
    fun bonuriZilnice(): Comanda
    fun citesteDataOra(): Comanda
    fun numerar(sumaBani: Long): Comanda

    /** Numărul bonului din răspunsurile la 48/49/56 (câmpurile de după codul de eroare). */
    fun numarBon(campuri: List<String>): Long?
    fun subtotalBani(campuri: List<String>): Long
    fun rezultatPlata(campuri: List<String>): RezultatPlata
    fun stareTranzactie(campuri: List<String>): StareTranzactie
    fun infoDispozitiv(campuri: List<String>): InfoDispozitiv
    fun rezultatRaport(campuri: List<String>): RezultatRaport
    fun rezultatUltimulZ(campuri: List<String>): RezultatRaport
    /** Modul de plată al aparatului ("0", "1"…) → suma încasată azi, în bani. */
    fun rezultatPlatiZilnice(campuri: List<String>): Map<String, Long>
    fun rezultatBonuriZilnice(campuri: List<String>): Int
    fun rezultatNumerar(campuri: List<String>): RezultatNumerar

    fun decodeazaStare(octeti: ByteArray): StareImprimanta

    /** Mesaj în română pentru un cod de eroare întors de aparat. */
    fun mesajEroare(cod: Int): String
}
