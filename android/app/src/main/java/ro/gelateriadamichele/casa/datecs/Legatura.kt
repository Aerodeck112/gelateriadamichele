package ro.gelateriadamichele.casa.datecs

import java.io.IOException
import java.io.InputStream
import java.io.OutputStream
import java.util.ArrayDeque
import java.util.concurrent.LinkedBlockingQueue
import java.util.concurrent.TimeUnit

/**
 * Legătura nu mai poate fi folosită sau aparatul nu răspunde.
 * [cerereTrimisa] spune dacă cererea a apucat să plece spre aparat (deci e posibil să fi fost
 * executată chiar dacă răspunsul nu a mai ajuns).
 */
class ExceptieLegatura(mesaj: String, val cerereTrimisa: Boolean, cauza: Throwable? = null) :
    IOException(mesaj, cauza)

/** Jurnalul ultimelor cadre, în hex, pentru tehnician. Datele sensibile (parole) nu apar. */
class JurnalCadre(private val capacitate: Int = 200) {
    class Intrare(val moment: Long, val directie: String, val text: String)

    private val intrari = ArrayDeque<Intrare>()

    @Synchronized
    fun adauga(directie: String, text: String) {
        if (intrari.size >= capacitate) intrari.removeFirst()
        intrari.addLast(Intrare(System.currentTimeMillis(), directie, text))
    }

    @Synchronized
    fun continut(): List<Intrare> = intrari.toList()

    @Synchronized
    fun goleste() = intrari.clear()
}

/**
 * Protocolul de nivel jos: trimite o comandă și așteaptă răspunsul, cu retransmitere.
 *
 *  - NAK (15h): aparatul a primit un cadru stricat → retrimitem ACELAȘI cadru (același SEQ);
 *  - SYN (16h): aparatul lucrează → continuăm să așteptăm;
 *  - fără niciun octet timp de [timeoutMs] → retrimitem același cadru (același SEQ). Conform
 *    manualului, aparatul nu execută a doua oară o comandă cu același SEQ, ci repetă răspunsul;
 *  - după [incercari] transmisii fără răspuns → [ExceptieLegatura].
 *
 * Citirea se face pe un fir separat, pentru că fluxul Bluetooth nu are timeout la citire.
 */
class LegaturaDatecs(
    private val intrare: InputStream,
    private val iesire: OutputStream,
    private val timeoutMs: Long = 500,
    private val incercari: Int = 4,
    private val asteptareMaximaMs: Long = 90_000,
    val jurnal: JurnalCadre = JurnalCadre(),
) {
    class Raspuns(val comanda: Int, val date: ByteArray, val stare: ByteArray)

    private val coada = LinkedBlockingQueue<Int>()
    @Volatile private var inchisa = false
    private var seq = Cadru.SEQ_MAX // prima comandă pleacă cu 20h

    private val cititor = Thread({
        try {
            while (!inchisa) {
                val b = intrare.read()
                if (b < 0) break
                coada.put(b)
            }
        } catch (_: IOException) {
        } finally {
            coada.offer(SFARSIT)
        }
    }, "datecs-citire").apply { isDaemon = true; start() }

    /** SEQ-ul ultimei comenzi trimise (pentru teste și diagnostic). */
    val secventaCurenta: Int get() = seq

    /** Pentru teste: stabilește SEQ-ul de la care se continuă. */
    internal fun seteazaSecventa(valoare: Int) { seq = valoare }

    @Synchronized
    fun executa(comanda: Int, date: ByteArray, sensibil: Boolean = false): Raspuns {
        if (inchisa) throw ExceptieLegatura("Legătura cu casa de marcat este închisă", false)
        seq = Cadru.secventaUrmatoare(seq)
        val cadru = Cadru.construiesteCerere(seq, comanda, date)
        // Octeți rătăciți de la o comandă anterioară nu trebuie luați drept răspuns.
        while (coada.peek().let { it != null && it != SFARSIT }) coada.poll()

        var trimis = false
        val limita = System.currentTimeMillis() + asteptareMaximaMs
        for (incercare in 1..incercari) {
            try {
                iesire.write(cadru)
                iesire.flush()
            } catch (e: IOException) {
                throw ExceptieLegatura("Nu s-a putut trimite comanda către casa de marcat", trimis, e)
            }
            trimis = true
            jurnal.adauga(
                if (incercare == 1) "→" else "→ (retransmis)",
                if (sensibil) Cadru.inHex(cadru.copyOfRange(0, 10)) + " «date ascunse»" else Cadru.inHex(cadru),
            )
            val raspuns = asteaptaRaspuns(comanda, limita)
            if (raspuns != null) return raspuns
        }
        throw ExceptieLegatura("Casa de marcat nu răspunde", true)
    }

    /** Întoarce răspunsul sau null dacă trebuie retransmis cadrul. */
    private fun asteaptaRaspuns(comanda: Int, limita: Long): Raspuns? {
        while (true) {
            if (System.currentTimeMillis() > limita) {
                throw ExceptieLegatura("Casa de marcat lucrează de prea mult timp fără răspuns", true)
            }
            val b = coada.poll(timeoutMs, TimeUnit.MILLISECONDS)
            when (b) {
                null -> { jurnal.adauga("…", "fără răspuns în $timeoutMs ms"); return null }
                SFARSIT -> {
                    coada.offer(SFARSIT)
                    inchisa = true
                    throw ExceptieLegatura("Legătura cu casa de marcat s-a întrerupt", true)
                }
                Cadru.NAK -> { jurnal.adauga("←", "15 (NAK)"); return null }
                Cadru.SYN -> continue
                Cadru.PREAMBUL -> {
                    val cadru = citesteRestulCadrului() ?: return null
                    val continut = try {
                        Cadru.despacheteaza(cadru, raspuns = true)
                    } catch (e: CadruInvalid) {
                        jurnal.adauga("←", Cadru.inHex(cadru) + "  ✗ " + e.message)
                        return null
                    }
                    jurnal.adauga("←", Cadru.inHex(cadru))
                    if (continut.seq != seq || continut.comanda != comanda) {
                        // Răspuns întârziat la altă comandă: îl ignorăm și așteptăm în continuare.
                        jurnal.adauga("…", "răspuns ignorat (alt SEQ/CMD)")
                        continue
                    }
                    return Raspuns(continut.comanda, continut.date, continut.stare!!)
                }
                else -> continue // zgomot pe linie
            }
        }
    }

    /** Citește de după 01 până la 03 inclusiv. Null dacă octeții nu mai vin (retransmitem). */
    private fun citesteRestulCadrului(): ByteArray? {
        val antet = ByteArray(4)
        for (i in 0 until 4) antet[i] = (urmatorulOctet() ?: return null).toByte()
        val lungimeCorp = try {
            Cadru.decodificaCuvant(antet) - 0x20
        } catch (e: CadruInvalid) {
            jurnal.adauga("←", "01 " + Cadru.inHex(antet) + "  ✗ " + e.message)
            return null
        }
        if (lungimeCorp < 19 || lungimeCorp > 600) {
            jurnal.adauga("←", "01 " + Cadru.inHex(antet) + "  ✗ lungime imposibilă")
            return null
        }
        val cadru = ByteArray(1 + lungimeCorp + 5)
        cadru[0] = Cadru.PREAMBUL.toByte()
        antet.copyInto(cadru, 1)
        for (i in 5 until cadru.size) cadru[i] = (urmatorulOctet() ?: return null).toByte()
        return cadru
    }

    private fun urmatorulOctet(): Int? {
        val b = coada.poll(timeoutMs, TimeUnit.MILLISECONDS) ?: return null
        if (b == SFARSIT) {
            coada.offer(SFARSIT)
            inchisa = true
            throw ExceptieLegatura("Legătura cu casa de marcat s-a întrerupt", true)
        }
        return b
    }

    val esteInchisa: Boolean get() = inchisa

    fun inchide() {
        inchisa = true
        try { intrare.close() } catch (_: IOException) {}
        try { iesire.close() } catch (_: IOException) {}
        cititor.interrupt()
    }

    private companion object {
        const val SFARSIT = -1
    }
}
