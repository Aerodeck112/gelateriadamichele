package ro.gelateriadamichele.casa.nucleu

import java.text.Normalizer

/**
 * Transformă textul în ASCII simplu pentru tipărire pe casa de marcat. Pagina de cod a
 * aparatului nu este cunoscută, așa că diacriticele românești sunt înlocuite cu litera de bază.
 */
object Transliterare {

    private val directe = mapOf(
        'ă' to "a", 'â' to "a", 'î' to "i", 'ș' to "s", 'ş' to "s", 'ț' to "t", 'ţ' to "t",
        'Ă' to "A", 'Â' to "A", 'Î' to "I", 'Ș' to "S", 'Ş' to "S", 'Ț' to "T", 'Ţ' to "T",
        '„' to "\"", '”' to "\"", '“' to "\"", '’' to "'", '‘' to "'", '–' to "-", '—' to "-",
        '…' to "...", 'ß' to "ss", 'Æ' to "AE", 'æ' to "ae", 'Ø' to "O", 'ø' to "o",
        'Đ' to "D", 'đ' to "d", 'Ł' to "L", 'ł' to "l", '€' to "EUR", '\u00A0' to " ",
    )

    /** Text ASCII (20h–7Eh), fără caractere de control, fără spații duble, tăiat la [lungimeMaxima]. */
    fun inAscii(text: String, lungimeMaxima: Int = Int.MAX_VALUE): String {
        val sb = StringBuilder(text.length)
        for (c in text) {
            val direct = directe[c]
            when {
                direct != null -> sb.append(direct)
                c.code < 0x20 || c.code == 0x7F -> sb.append(' ')
                c.code < 0x7F -> sb.append(c)
                else -> {
                    // Alte litere cu semne (é, ü, ő…): descompunem și păstrăm litera de bază.
                    val baza = Normalizer.normalize(c.toString(), Normalizer.Form.NFD)
                        .filter { it.code in 0x20..0x7E }
                    sb.append(if (baza.isEmpty()) "?" else baza)
                }
            }
        }
        val curat = sb.toString().replace(Regex(" {2,}"), " ").trim()
        return if (curat.length > lungimeMaxima) curat.substring(0, lungimeMaxima).trimEnd() else curat
    }
}
