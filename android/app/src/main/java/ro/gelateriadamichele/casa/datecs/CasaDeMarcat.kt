package ro.gelateriadamichele.casa.datecs

/**
 * Aparatul a răspuns cu o eroare (cod diferit de 0) sau fără date (comandă respinsă).
 * În acest caz se știe sigur că operațiunea NU s-a executat.
 */
class ExceptieDispozitiv(
    val comanda: Int,
    val cod: Int?,
    mesaj: String,
    val stare: StareImprimanta?,
) : Exception(mesaj) {
    val detaliu: String
        get() = "Comanda $comanda, " + (if (cod != null) "cod de eroare $cod" else "răspuns fără date") +
            (stare?.let { ", stare " + Cadru.inHex(it.octeti) } ?: "")
}

/**
 * Operațiunile casei de marcat, peste legătura de nivel jos și un dialect.
 * Fiecare metodă aruncă [ExceptieLegatura] (nu se știe dacă s-a executat),
 * [ExceptieDispozitiv] (sigur nu s-a executat) sau [RaspunsNeinteles].
 */
class CasaDeMarcat(
    private val legatura: LegaturaDatecs,
    val dialect: DialectDatecs,
    val config: ConfigOperator,
) {
    class Raspuns(val campuri: List<String>, val stare: StareImprimanta)

    @Volatile var ultimaStare: StareImprimanta? = null
        private set

    val jurnal: JurnalCadre get() = legatura.jurnal

    /** Trimite comanda; aruncă [ExceptieDispozitiv] dacă aparatul întoarce o eroare. */
    fun cere(c: Comanda): Raspuns {
        val brut = legatura.executa(c.cod, codifica(c.date), c.sensibil)
        val stare = dialect.decodeazaStare(brut.stare)
        ultimaStare = stare
        val text = String(brut.date, Charsets.ISO_8859_1)
        if (text.isEmpty()) {
            val motiv = (stare.eroriComanda + stare.blocante).ifEmpty {
                listOf("Casa de marcat a respins comanda fără explicație.")
            }.joinToString(" ")
            throw ExceptieDispozitiv(c.cod, null, motiv, stare)
        }
        val campuri = text.split('\t')
        val cod = campuri[0].trim().toIntOrNull()
            ?: throw RaspunsNeinteles("Răspuns neașteptat la comanda ${c.cod}: nu începe cu un cod de eroare")
        if (cod != 0) {
            // Unele probleme (hârtie, capac) se văd mai clar în octeții de stare.
            val mesaj = stare.blocante.firstOrNull() ?: dialect.mesajEroare(cod)
            throw ExceptieDispozitiv(c.cod, cod, mesaj, stare)
        }
        return Raspuns(campuri.drop(1), stare)
    }

    private fun codifica(date: String): ByteArray =
        ByteArray(date.length) { i ->
            val c = date[i].code
            (if (c == 0x09 || c in 0x20..0xFF) c else '?'.code).toByte()
        }

    fun diagnostic(): InfoDispozitiv = dialect.infoDispozitiv(cere(dialect.diagnostic()).campuri)

    fun stare(): StareImprimanta = cere(dialect.citesteStare()).stare

    fun stareTranzactie(): StareTranzactie = dialect.stareTranzactie(cere(dialect.stareTranzactie()).campuri)

    fun dataOra(): String = cere(dialect.citesteDataOra()).campuri.getOrElse(0) { "" }.trim()

    fun anuleazaBon() { cere(dialect.anuleazaBonFiscal()) }

    /** Tipărește un bon NEFISCAL cu textele date. Nu are nicio valoare fiscală. */
    fun bonNefiscal(randuri: List<String>) {
        cere(dialect.deschideBonNefiscal())
        try {
            for (r in randuri) cere(dialect.textNefiscal(r))
        } finally {
            cere(dialect.inchideBonNefiscal())
        }
    }

    fun raport(tip: TipRaport): RezultatRaport = dialect.rezultatRaport(cere(dialect.raport(tip)).campuri)

    /** Totalurile zilei citite înainte de Raportul Z (opționale: null dacă aparatul nu le dă). */
    class TotaluriZi(val numerarBani: Long?, val cardBani: Long?, val bonuri: Int?)

    fun totaluriZi(): TotaluriZi {
        val plati = try {
            dialect.rezultatPlatiZilnice(cere(dialect.platiZilnice()).campuri)
        } catch (e: ExceptieLegatura) { throw e } catch (_: Exception) { null }
        val bonuri = try {
            dialect.rezultatBonuriZilnice(cere(dialect.bonuriZilnice()).campuri)
        } catch (e: ExceptieLegatura) { throw e } catch (_: Exception) { null }
        return TotaluriZi(
            numerarBani = plati?.let { p -> config.coduriPlata["numerar"]?.let { p[it] } },
            cardBani = plati?.let { p -> config.coduriPlata["card"]?.let { p[it] } },
            bonuri = bonuri,
        )
    }

    /** Datele ultimului Raport Z scris în memoria fiscală, sau null dacă nu există niciunul. */
    fun ultimulRaportZ(): RezultatRaport? = try {
        dialect.rezultatUltimulZ(cere(dialect.ultimulRaportZ()).campuri)
    } catch (_: ExceptieDispozitiv) {
        null
    } catch (_: RaspunsNeinteles) {
        null
    }
}
