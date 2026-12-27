package ro.gelateriadamichele.casa.nucleu

/** Un produs din catalogul primit de la server. */
data class Produs(
    val plu: String,
    val nume: String,
    val pretBani: Long,
    val grupaTva: String,
    val categorie: String,
    val culoare: String?,
)

/** Un mod de plată acceptat de server: „numerar” sau „card”. */
data class ModPlata(val cod: String, val nume: String)

data class Catalog(
    val versiune: String,
    val casa: String,
    val locatie: String,
    val produse: List<Produs>,
    val plati: List<ModPlata>,
) {
    /** Categoriile în ordinea în care apar în catalog. */
    val categorii: List<String> get() = produse.map { it.categorie }.distinct()
}

/** O linie de bon: produs, cantitate (miimi) și prețul unitar la momentul vânzării. */
data class LinieBon(
    val plu: String,
    val nume: String,
    val grupaTva: String,
    val pretUnitarBani: Long,
    val cantitateMiimi: Long,
) {
    val valoareBani: Long get() = Bani.valoareLinie(pretUnitarBani, cantitateMiimi)
}

/** O plată pe bon. [sumaBani] este suma care stinge bonul; [primitBani] este ce a dat clientul. */
data class PlataBon(val cod: String, val sumaBani: Long, val primitBani: Long = sumaBani)

/** Cererea de emitere a unui bon fiscal. */
data class CerereBon(
    val uuid: String,
    val linii: List<LinieBon>,
    val plati: List<PlataBon>,
) {
    val totalBani: Long get() = linii.sumOf { it.valoareBani }
}

/** O vânzare confirmată de casa de marcat (bon închis), gata de raportat la server. */
data class Vanzare(
    val uuid: String,
    val numarBon: String,
    val emisLaIso: String,
    val linii: List<LinieBon>,
    val plati: List<PlataBon>,
    val totalBani: Long,
)

/** Coșul de pe ecranul de vânzare. */
class Cos {
    private val linii = LinkedHashMap<String, LinieBon>()

    val continut: List<LinieBon> get() = linii.values.toList()
    val totalBani: Long get() = linii.values.sumOf { it.valoareBani }
    val esteGol: Boolean get() = linii.isEmpty()
    val numarArticole: Long get() = linii.values.sumOf { it.cantitateMiimi } / 1000

    fun adauga(p: Produs) {
        val existenta = linii[p.plu]
        // Dacă prețul s-a schimbat între timp în catalog, linia existentă păstrează prețul ei.
        linii[p.plu] = existenta?.copy(cantitateMiimi = existenta.cantitateMiimi + 1000)
            ?: LinieBon(p.plu, p.nume, p.grupaTva, p.pretBani, 1000)
    }

    fun plus(plu: String) {
        linii[plu]?.let { linii[plu] = it.copy(cantitateMiimi = it.cantitateMiimi + 1000) }
    }

    fun minus(plu: String) {
        val l = linii[plu] ?: return
        if (l.cantitateMiimi <= 1000) linii.remove(plu) else linii[plu] = l.copy(cantitateMiimi = l.cantitateMiimi - 1000)
    }

    fun sterge(plu: String) { linii.remove(plu) }
    fun goleste() { linii.clear() }
}
