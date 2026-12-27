package ro.gelateriadamichele.casa.datecs

/**
 * Încadrarea mesajelor pentru casele de marcat Datecs (protocolul „împachetat”).
 *
 *  gazdă → aparat:  01 LEN SEQ CMD DATE 05 BCC 03
 *  aparat → gazdă:  01 LEN SEQ CMD DATE 04 STARE(8) 05 BCC 03
 *
 * LEN, CMD și BCC au câte 4 octeți: fiecare cifră hexazecimală + 30h (1AE3h → 31 3A 3E 33).
 * LEN = numărul de octeți de după 01 până la 05 inclusiv, plus 20h.
 * BCC = suma octeților de după 01 până la 05 inclusiv.
 *
 * Acest fișier nu depinde de dialectul comenzilor (ce parametri are fiecare comandă).
 */
object Cadru {
    const val PREAMBUL = 0x01
    const val SEPARATOR = 0x04
    const val POSTAMBUL = 0x05
    const val TERMINATOR = 0x03
    const val NAK = 0x15
    const val SYN = 0x16

    const val SEQ_MIN = 0x20
    const val SEQ_MAX = 0xFF

    /** Lungimea maximă a câmpului de date gazdă → aparat, conform manualului seriei X. */
    const val DATE_MAX = 213
    const val OCTETI_STARE = 8

    /** Un număr pe 16 biți ca 4 octeți „cifră + 30h”. */
    fun codificaCuvant(valoare: Int): ByteArray {
        require(valoare in 0..0xFFFF) { "Valoare în afara intervalului: $valoare" }
        return ByteArray(4) { i -> (((valoare shr (12 - 4 * i)) and 0x0F) + 0x30).toByte() }
    }

    fun decodificaCuvant(octeti: ByteArray, pozitie: Int = 0): Int {
        var v = 0
        for (i in 0 until 4) {
            val b = octeti[pozitie + i].toInt() and 0xFF
            if (b !in 0x30..0x3F) throw CadruInvalid("Cifră invalidă în cadru: ${hex(b)}")
            v = (v shl 4) or (b - 0x30)
        }
        return v
    }

    fun secventaUrmatoare(seq: Int): Int = if (seq >= SEQ_MAX || seq < SEQ_MIN) SEQ_MIN else seq + 1

    private fun suma(octeti: ByteArray, deLa: Int, panaLa: Int): Int {
        var s = 0
        for (i in deLa until panaLa) s += octeti[i].toInt() and 0xFF
        return s and 0xFFFF
    }

    /** Construiește cadrul unei cereri (gazdă → aparat). */
    fun construiesteCerere(seq: Int, comanda: Int, date: ByteArray): ByteArray {
        require(seq in SEQ_MIN..SEQ_MAX) { "SEQ invalid: $seq" }
        require(date.size <= DATE_MAX) { "Date prea lungi pentru un cadru: ${date.size} octeți" }
        return impacheteaza(seq, comanda, date, null)
    }

    /** Construiește cadrul unui răspuns (aparat → gazdă). Folosit de simulatorul din teste. */
    fun construiesteRaspuns(seq: Int, comanda: Int, date: ByteArray, stare: ByteArray): ByteArray {
        require(stare.size == OCTETI_STARE) { "Starea trebuie să aibă 8 octeți" }
        return impacheteaza(seq, comanda, date, stare)
    }

    private fun impacheteaza(seq: Int, comanda: Int, date: ByteArray, stare: ByteArray?): ByteArray {
        val lungimeCorp = 4 + 1 + 4 + date.size + (if (stare != null) 1 + stare.size else 0) + 1
        val cadru = ByteArray(1 + lungimeCorp + 4 + 1)
        var p = 0
        cadru[p++] = PREAMBUL.toByte()
        codificaCuvant(lungimeCorp + 0x20).copyInto(cadru, p); p += 4
        cadru[p++] = seq.toByte()
        codificaCuvant(comanda).copyInto(cadru, p); p += 4
        date.copyInto(cadru, p); p += date.size
        if (stare != null) {
            cadru[p++] = SEPARATOR.toByte()
            stare.copyInto(cadru, p); p += stare.size
        }
        cadru[p++] = POSTAMBUL.toByte()
        codificaCuvant(suma(cadru, 1, p)).copyInto(cadru, p); p += 4
        cadru[p] = TERMINATOR.toByte()
        return cadru
    }

    /** Conținutul unui cadru despachetat și verificat. [stare] este null la cereri. */
    class Continut(val seq: Int, val comanda: Int, val date: ByteArray, val stare: ByteArray?)

    /**
     * Verifică și despachetează un cadru complet (de la 01 la 03 inclusiv).
     * @param raspuns true pentru cadre aparat → gazdă (cu 04 + 8 octeți de stare).
     */
    fun despacheteaza(cadru: ByteArray, raspuns: Boolean): Continut {
        val minim = 1 + 4 + 1 + 4 + (if (raspuns) 9 else 0) + 1 + 4 + 1
        if (cadru.size < minim) throw CadruInvalid("Cadru prea scurt (${cadru.size} octeți)")
        if ((cadru[0].toInt() and 0xFF) != PREAMBUL) throw CadruInvalid("Lipsește preambulul 01h")
        if ((cadru[cadru.size - 1].toInt() and 0xFF) != TERMINATOR) throw CadruInvalid("Lipsește terminatorul 03h")
        val lungimeCorp = decodificaCuvant(cadru, 1) - 0x20
        if (lungimeCorp != cadru.size - 6) throw CadruInvalid("LEN nu corespunde lungimii cadrului")
        val pozPost = lungimeCorp // indexul octetului 05
        if ((cadru[pozPost].toInt() and 0xFF) != POSTAMBUL) throw CadruInvalid("Lipsește postambulul 05h")
        val bccPrimit = decodificaCuvant(cadru, pozPost + 1)
        val bccCalculat = suma(cadru, 1, pozPost + 1)
        if (bccPrimit != bccCalculat) throw CadruInvalid("Sumă de control greșită")
        val seq = cadru[5].toInt() and 0xFF
        val comanda = decodificaCuvant(cadru, 6)
        return if (raspuns) {
            val pozSep = pozPost - 1 - OCTETI_STARE
            if (pozSep < 10 || (cadru[pozSep].toInt() and 0xFF) != SEPARATOR) {
                throw CadruInvalid("Lipsește separatorul 04h dinaintea stării")
            }
            Continut(seq, comanda, cadru.copyOfRange(10, pozSep), cadru.copyOfRange(pozSep + 1, pozPost))
        } else {
            Continut(seq, comanda, cadru.copyOfRange(10, pozPost), null)
        }
    }

    fun hex(b: Int): String = (b and 0xFF).toString(16).uppercase().padStart(2, '0') + "h"

    fun inHex(octeti: ByteArray): String =
        octeti.joinToString(" ") { (it.toInt() and 0xFF).toString(16).uppercase().padStart(2, '0') }
}

class CadruInvalid(mesaj: String) : Exception(mesaj)
