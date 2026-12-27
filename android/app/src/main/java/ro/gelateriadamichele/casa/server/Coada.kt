package ro.gelateriadamichele.casa.server

/** Un mesaj care trebuie să ajungă la server (o vânzare sau un Raport Z). */
data class ElementCoada(
    val uuid: String,
    val tip: String,
    val payload: String,
    val creatLa: Long,
    val incercari: Int = 0,
    val urmatoareaIncercare: Long = 0,
    val ultimaEroare: String? = null,
    val trimisLa: Long? = null,
    val respins: Boolean = false,
) {
    companion object {
        const val TIP_VANZARE = "vanzare"
        const val TIP_RAPORT_Z = "raport_z"
    }
}

/** Stocarea cozii (SQLite pe tabletă, în memorie în teste). */
interface StocareCoada {
    /** Adaugă elementul; întoarce false (fără să modifice nimic) dacă uuid-ul există deja. */
    fun adauga(element: ElementCoada): Boolean
    /** Elementele netrimise a căror următoare încercare a sosit, în ordinea creării. */
    fun scadente(acum: Long): List<ElementCoada>
    fun marcheazaTrimis(uuid: String, la: Long)
    fun marcheazaEsec(uuid: String, eroare: String, urmatoareaIncercare: Long, respins: Boolean)
    fun numarNetrimise(tip: String? = null): Int
}

sealed class RezultatTrimitere {
    /** Serverul a primit mesajul (sau îl avea deja — trimiterea este idempotentă pe uuid). */
    object Acceptat : RezultatTrimitere()
    /** Serverul refuză mesajul ca invalid. NU îl ștergem: rămâne în coadă și se reîncearcă rar. */
    data class Respins(val mesaj: String) : RezultatTrimitere()
    /** Rețea căzută sau server indisponibil: se reîncearcă cu pauze tot mai mari. */
    data class Temporar(val mesaj: String) : RezultatTrimitere()
    /** Serverul spune că dispozitivul a fost revocat. */
    object Revocat : RezultatTrimitere()
    /** Tokenul nu mai este recunoscut (401 fără „revocat”): tableta trebuie activată din nou. */
    object Neautorizat : RezultatTrimitere()
}

/**
 * Coada de trimitere către server. O vânzare emisă fiscal nu se pierde niciodată: rămâne în
 * coadă până când serverul o confirmă.
 */
class CoadaTrimitere(
    private val stocare: StocareCoada,
    private val trimite: (ElementCoada) -> RezultatTrimitere,
    private val ceas: () -> Long = System::currentTimeMillis,
) {
    data class Rezumat(
        val trimise: Int,
        val ramase: Int,
        val revocat: Boolean,
        val ultimaEroare: String?,
        val neautorizat: Boolean = false,
    )

    fun adauga(uuid: String, tip: String, payload: String): Boolean =
        stocare.adauga(ElementCoada(uuid, tip, payload, ceas()))

    /** Încearcă să trimită tot ce este scadent. Se oprește la prima eroare de rețea. */
    @Synchronized
    fun proceseaza(): Rezumat {
        var trimise = 0
        var eroare: String? = null
        var revocat = false
        var neautorizat = false
        for (e in stocare.scadente(ceas())) {
            when (val r = try { trimite(e) } catch (ex: Exception) { RezultatTrimitere.Temporar(ex.message ?: ex.javaClass.simpleName) }) {
                is RezultatTrimitere.Acceptat -> { stocare.marcheazaTrimis(e.uuid, ceas()); trimise++ }
                is RezultatTrimitere.Respins -> {
                    eroare = r.mesaj
                    stocare.marcheazaEsec(e.uuid, r.mesaj, ceas() + PAUZA_RESPINS_MS, respins = true)
                }
                is RezultatTrimitere.Temporar -> {
                    eroare = r.mesaj
                    stocare.marcheazaEsec(e.uuid, r.mesaj, ceas() + pauza(e.incercari), respins = false)
                    return Rezumat(trimise, stocare.numarNetrimise(), false, eroare)
                }
                is RezultatTrimitere.Revocat -> { revocat = true; eroare = "Dispozitiv revocat"; break }
                is RezultatTrimitere.Neautorizat -> { neautorizat = true; eroare = "Tableta trebuie activată din nou"; break }
            }
        }
        return Rezumat(trimise, stocare.numarNetrimise(), revocat, eroare, neautorizat)
    }

    companion object {
        const val PAUZA_MINIMA_MS = 15_000L
        const val PAUZA_MAXIMA_MS = 15 * 60_000L
        const val PAUZA_RESPINS_MS = 60 * 60_000L

        /** Pauza înaintea următoarei încercări: 15 s, 30 s, 1 min … cel mult 15 min. */
        fun pauza(incercariAnterioare: Int): Long {
            val n = incercariAnterioare.coerceIn(0, 10)
            return (PAUZA_MINIMA_MS shl n).coerceAtMost(PAUZA_MAXIMA_MS)
        }
    }
}
