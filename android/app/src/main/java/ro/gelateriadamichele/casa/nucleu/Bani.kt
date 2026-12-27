package ro.gelateriadamichele.casa.nucleu

/**
 * Sume de bani ca numere întregi de bani (1 leu = 100 bani) și cantități ca miimi
 * (1 bucată = 1000). Nu folosim niciodată virgulă mobilă pentru bani.
 */
object Bani {

    /** Format pentru casa de marcat: două zecimale, separator punct. Ex.: 1250 → "12.50". */
    fun formatPret(bani: Long): String {
        val semn = if (bani < 0) "-" else ""
        val abs = Math.abs(bani)
        return semn + (abs / 100) + "." + (abs % 100).toString().padStart(2, '0')
    }

    /** Format pentru casa de marcat și server: trei zecimale. Ex.: 2000 → "2.000". */
    fun formatCantitate(miimi: Long): String {
        require(miimi >= 0) { "Cantitate negativă" }
        return (miimi / 1000).toString() + "." + (miimi % 1000).toString().padStart(3, '0')
    }

    /** Format pentru ecran: "12,50 lei". */
    fun afiseaza(bani: Long): String = formatPret(bani).replace('.', ',') + " lei"

    /** Cantitate pentru ecran: "2" sau "0,5". */
    fun afiseazaCantitate(miimi: Long): String {
        if (miimi % 1000 == 0L) return (miimi / 1000).toString()
        return formatCantitate(miimi).trimEnd('0').replace('.', ',')
    }

    /**
     * Citește o sumă tastată de vânzător ("12", "12,5", "12.50"). Întoarce bani sau null
     * dacă textul nu este o sumă validă.
     */
    fun parseazaSuma(text: String): Long? {
        val t = text.trim().replace(',', '.')
        if (!Regex("""\d{1,7}(\.\d{0,2})?""").matches(t)) return null
        val parti = t.split('.')
        val lei = parti[0].toLong()
        val zecimale = parti.getOrElse(1) { "" }.padEnd(2, '0')
        return lei * 100 + zecimale.toLong()
    }

    /**
     * Citește o sumă din răspunsul casei de marcat ("12.50"). Dacă aparatul răspunde fără
     * punct zecimal (monedă fără zecimale), valoarea este tratată ca lei întregi.
     */
    fun parseazaDispozitiv(text: String): Long {
        val t = text.trim()
        val m = Regex("""(-?)(\d+)(?:\.(\d{1,2}))?""").matchEntire(t)
            ?: throw NumberFormatException("Sumă invalidă de la casa de marcat: \"$text\"")
        val lei = m.groupValues[2].toLong()
        val zecimale = m.groupValues[3].padEnd(2, '0').toLong()
        val v = lei * 100 + zecimale
        return if (m.groupValues[1] == "-") -v else v
    }

    /** Valoarea unei linii: preț × cantitate, rotunjit la ban (jumătatea în sus). */
    fun valoareLinie(pretBani: Long, cantitateMiimi: Long): Long =
        (pretBani * cantitateMiimi + 500) / 1000
}
