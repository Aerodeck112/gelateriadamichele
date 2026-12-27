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

    /** Numerarul din sertar și totalurile de intrări/ieșiri ale zilei (suma 0: nu tipărește nimic). */
    fun numerarInSertar(): RezultatNumerar = dialect.rezultatNumerar(cere(dialect.numerar(0)).campuri)

    class MiscareNumerar(val rezultat: RezultatNumerar, val recuperat: Boolean)

    /**
     * Intrare (sumă pozitivă) sau ieșire (sumă negativă) de numerar. Dacă legătura se rupe după
     * trimiterea comenzii, întreabă aparatul dacă totalul zilei s-a schimbat, ca operațiunea să
     * nu fie făcută de două ori. Aruncă [ExceptieLegatura] dacă nu se poate lămuri.
     */
    fun miscareNumerar(sumaBani: Long, pauzaMs: Long = 1500): MiscareNumerar {
        require(sumaBani != 0L) { "Suma trebuie să fie diferită de zero." }
        val inainte = numerarInSertar()
        return try {
            MiscareNumerar(dialect.rezultatNumerar(cere(dialect.numerar(sumaBani)).campuri), false)
        } catch (e: ExceptieLegatura) {
            if (!e.cerereTrimisa) throw e
            val dupa = try { Thread.sleep(pauzaMs); numerarInSertar() } catch (_: Exception) { throw e }
            val facut = if (sumaBani > 0) dupa.intrariBani == inainte.intrariBani + sumaBani
            else dupa.iesiriBani == inainte.iesiriBani - sumaBani
            if (facut) MiscareNumerar(dupa, true)
            else if (dupa == inainte) throw ExceptieLegatura("Legătura s-a întrerupt; casa de marcat arată că operațiunea NU a fost făcută.", cerereTrimisa = false, cauza = e)
            else throw e
        }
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
