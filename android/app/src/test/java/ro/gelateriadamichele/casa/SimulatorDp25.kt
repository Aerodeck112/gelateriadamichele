package ro.gelateriadamichele.casa

import ro.gelateriadamichele.casa.datecs.Cadru
import ro.gelateriadamichele.casa.datecs.CadruInvalid
import ro.gelateriadamichele.casa.nucleu.Bani
import java.io.IOException
import java.io.InputStream
import java.io.OutputStream
import java.io.PipedInputStream
import java.io.PipedOutputStream

/**
 * Simulator de casă de marcat Datecs (dialectul „X”) peste fluxuri legate (pipe), FOLOSIT DOAR
 * ÎN TESTE. Implementează comenzile 38/39/42/48/49/51/53/56/60/62/64/69/74/76/90/110 și poate
 * provoca defecte de transmisie: NAK, SYN, cadre pierdute, răspunsuri pierdute sau stricate,
 * legătură ruptă.
 *
 * Nu există în aplicația livrată: aplicația nu poate „emite” niciun bon fără aparatul real.
 */
class SimulatorDp25(private val parola: String = "0000") {

    class Conexiune(val intrare: InputStream, val iesire: OutputStream)
    class BonInchis(val numar: Long, val totalBani: Long, val platitBani: Long)

    // --- defecte programabile ---
    @Volatile var nakUrmatoarele = 0
    @Volatile var synInainteDeRaspuns = 0
    @Volatile var pauzaSynMs = 30L
    @Volatile var cadreIgnorate = 0
    /** Câte cadre mai sunt primite normal înainte ca [cadreIgnorate] să înceapă. */
    @Volatile var cadreLasateInainteDeIgnorare = 0
    @Volatile var raspunsuriStricate = 0
    val raspunsuriPierdute = HashMap<Int, Int>()
    /** comandă → câte răspunsuri trec înainte ca pierderile de mai sus să înceapă. */
    val raspunsuriLasateInainte = HashMap<Int, Int>()
    /** comandă → coduri de eroare pentru execuțiile următoare (0 = fără eroare). */
    val eroriProgramate = HashMap<Int, ArrayDeque<Int>>()
    @Volatile var rupeLegaturaDupa: Int? = null
    @Volatile var rupeLegaturaInainteDe: Int? = null
    @Volatile var faraHartie = false
    @Volatile var refuzaAnulareDupaPlata = false
    /** Bani adăugați în plus la fiecare vânzare (pentru testul de nepotrivire a totalului). */
    @Volatile var eroareDeCalcul = 0L

    // --- ce s-a întâmplat ---
    val executii = HashMap<Int, Int>()
    val cadrePrimite = ArrayList<Pair<Int, Int>>()
    val bonuriInchise = ArrayList<BonInchis>()
    val bonuriNefiscale = ArrayList<List<String>>()
    @Volatile var bonuriAnulate = 0

    // --- starea aparatului ---
    private var numarCurent = 100L
    private var fiscalDeschis = false
    private var nefiscalDeschis = false
    private var articole = 0
    private var suma = 0L
    private var platit = 0L
    private var texte = ArrayList<String>()
    private var numarZ = 41
    private val totaluri = LongArray(8)
    private var totaluriBon = LongArray(8)
    private var ultimulZ = LongArray(8)
    private var ultimulSeq = -1
    private var ultimulRaspuns: ByteArray? = null
    private var comandaInvalida = false
    private val platiZi = LongArray(6)
    private var platiBon = LongArray(6)
    private var bonuriZi = 0
    var numerarSertar = 0L
    var intrariZi = 0L
    var iesiriZi = 0L
    val miscariNumerar = ArrayList<Long>()

    /** Deschide o legătură nouă cu aparatul (starea aparatului se păstrează între legături). */
    fun conecteaza(): Conexiune {
        val gazdaSpreAparat = PipedInputStream(8192)
        val iesireGazda = PipedOutputStream(gazdaSpreAparat)
        val aparatSpreGazda = PipedOutputStream()
        val intrareGazda = PipedInputStream(aparatSpreGazda, 8192)
        Thread({ bucla(gazdaSpreAparat, aparatSpreGazda) }, "simulator-dp25").apply { isDaemon = true; start() }
        return Conexiune(intrareGazda, iesireGazda)
    }

    fun numarExecutii(comanda: Int): Int = synchronized(this) { executii[comanda] ?: 0 }

    fun programeazaEroare(comanda: Int, vararg coduri: Int) = synchronized(this) {
        eroriProgramate.getOrPut(comanda) { ArrayDeque() }.addAll(coduri.toList())
    }

    private fun bucla(intrare: InputStream, iesire: OutputStream) {
        try {
            while (true) {
                val b = intrare.read()
                if (b < 0) return
                if (b != Cadru.PREAMBUL) continue
                val antet = ByteArray(4) { intrare.read().toByte() }
                val corp = Cadru.decodificaCuvant(antet) - 0x20
                val cadru = ByteArray(1 + corp + 5)
                cadru[0] = 1
                antet.copyInto(cadru, 1)
                for (i in 5 until cadru.size) cadru[i] = intrare.read().toByte()
                val cerere = try {
                    Cadru.despacheteaza(cadru, raspuns = false)
                } catch (_: CadruInvalid) {
                    iesire.write(Cadru.NAK); iesire.flush(); continue
                }
                val raspuns: ByteArray? = synchronized(this) { trateaza(cerere) }
                if (raspuns === RUPE) { intrare.close(); iesire.close(); return }
                if (raspuns == null) continue
                if (raspuns.size > 1) {
                    repeat(synInainteDeRaspuns) {
                        iesire.write(Cadru.SYN); iesire.flush(); Thread.sleep(pauzaSynMs)
                    }
                }
                iesire.write(raspuns); iesire.flush()
            }
        } catch (_: IOException) {
        } catch (_: InterruptedException) {
        }
    }

    private val RUPE = ByteArray(0)

    /** Întoarce cadrul de trimis, null dacă nu se răspunde, sau [RUPE] dacă se rupe legătura. */
    private fun trateaza(cerere: Cadru.Continut): ByteArray? {
        cadrePrimite.add(cerere.seq to cerere.comanda)
        if (rupeLegaturaInainteDe == cerere.comanda) { rupeLegaturaInainteDe = null; return RUPE }
        if (cadreLasateInainteDeIgnorare > 0) cadreLasateInainteDeIgnorare--
        else if (cadreIgnorate > 0) { cadreIgnorate--; return null }
        if (nakUrmatoarele > 0) { nakUrmatoarele--; return byteArrayOf(Cadru.NAK.toByte()) }
        val cadruRaspuns = if (cerere.seq == ultimulSeq && ultimulRaspuns != null) {
            ultimulRaspuns!! // același SEQ: nu se execută din nou, se repetă răspunsul
        } else {
            executii[cerere.comanda] = (executii[cerere.comanda] ?: 0) + 1
            comandaInvalida = false
            val date = executa(cerere.comanda, String(cerere.date, Charsets.ISO_8859_1))
            Cadru.construiesteRaspuns(cerere.seq, cerere.comanda, date.toByteArray(Charsets.ISO_8859_1), stare()).also {
                ultimulSeq = cerere.seq; ultimulRaspuns = it
            }
        }
        if (rupeLegaturaDupa == cerere.comanda) { rupeLegaturaDupa = null; return RUPE }
        val lasate = raspunsuriLasateInainte[cerere.comanda] ?: 0
        if (lasate > 0) raspunsuriLasateInainte[cerere.comanda] = lasate - 1
        val pierdute = if (lasate > 0) 0 else raspunsuriPierdute[cerere.comanda] ?: 0
        return when {
            pierdute > 0 -> { raspunsuriPierdute[cerere.comanda] = pierdute - 1; null }
            raspunsuriStricate > 0 -> {
                raspunsuriStricate--
                cadruRaspuns.copyOf().also { it[it.size - 3] = (it[it.size - 3] xor 1) }
            }
            else -> cadruRaspuns
        }
    }

    private infix fun Byte.xor(v: Int): Byte = (this.toInt() xor v).toByte()

    private fun stare(): ByteArray {
        val s = ByteArray(8) { 0x80.toByte() }
        if (comandaInvalida) s[0] = (0x80 or 0x20 or 0x02).toByte()
        var b2 = 0x80
        if (fiscalDeschis) b2 = b2 or 0x08
        if (nefiscalDeschis) b2 = b2 or 0x20
        if (faraHartie) { b2 = b2 or 0x01; s[0] = (s[0].toInt() or 0x20).toByte() }
        s[2] = b2.toByte()
        s[4] = (0x80 or 0x04 or 0x02).toByte()
        s[5] = (0x80 or 0x10 or 0x08 or 0x02).toByte()
        return s
    }

    private fun eroareProgramata(comanda: Int): Int = eroriProgramate[comanda]?.removeFirstOrNull() ?: 0

    private fun executa(comanda: Int, date: String): String {
        val p = date.split('\t')
        val eroare = eroareProgramata(comanda)
        if (eroare != 0) return "$eroare\t"
        return when (comanda) {
            38 -> when {
                fiscalDeschis -> "-111047\t"
                nefiscalDeschis -> "-111046\t"
                faraHartie -> "-100403\t"
                else -> { nefiscalDeschis = true; texte = ArrayList(); numarCurent++; "0\t$numarCurent\t" }
            }
            42 -> if (!nefiscalDeschis) "-111016\t" else { texte.add(p[0]); "0\t" }
            39 -> if (!nefiscalDeschis) "-111016\t" else {
                nefiscalDeschis = false; bonuriNefiscale.add(texte); "0\t$numarCurent\t"
            }
            48 -> when {
                fiscalDeschis || nefiscalDeschis -> "-111015\t"
                faraHartie -> "-100403\t"
                p.size < 5 -> "-111002\t"
                p[1] != parola -> "-102002\t"
                else -> {
                    fiscalDeschis = true; articole = 0; suma = 0; platit = 0; totaluriBon = LongArray(8); platiBon = LongArray(6)
                    numarCurent++
                    "0\t$numarCurent\t"
                }
            }
            49 -> when {
                !fiscalDeschis -> "-111016\t"
                platit > 0 -> "-111018\t"
                p.size < 8 || p[0].isEmpty() -> "-111002\t"
                p[1].toIntOrNull() !in 1..8 -> "-111005\t"
                else -> {
                    val pret = Bani.parseazaDispozitiv(p[2])
                    val cantitate = if (p[3].isEmpty()) 1000L else
                        p[3].substringBefore('.').toLong() * 1000 + p[3].substringAfter('.', "0").padEnd(3, '0').toLong()
                    val valoare = Bani.valoareLinie(pret, cantitate) + eroareDeCalcul
                    suma += valoare; articole++
                    totaluriBon[p[1].toInt() - 1] += valoare
                    "0\t$numarCurent\t"
                }
            }
            51 -> if (!fiscalDeschis) "-111016\t" else
                "0\t$numarCurent\t${Bani.formatPret(suma)}\t" + totaluriBon.joinToString("") { Bani.formatPret(it) + "\t" }
            53 -> when {
                !fiscalDeschis -> "-111016\t"
                p[0] !in setOf("0", "1", "2", "3", "4", "5") -> "-111061\t"
                else -> {
                    val deIncasat = maxOf(suma - platit, 0)
                    platit += Bani.parseazaDispozitiv(p[1])
                    platiBon[p[0].toInt()] += minOf(Bani.parseazaDispozitiv(p[1]), deIncasat)
                    if (platit < suma) "0\tD\t${Bani.formatPret(suma - platit)}\t"
                    else "0\tR\t${Bani.formatPret(platit - suma)}\t"
                }
            }
            56 -> when {
                !fiscalDeschis -> "-111016\t"
                platit < suma -> "-111064\t"
                else -> {
                    fiscalDeschis = false
                    bonuriInchise.add(BonInchis(numarCurent, suma, platit))
                    for (i in 0 until 8) totaluri[i] += totaluriBon[i]
                    for (i in 0 until 6) platiZi[i] += platiBon[i]
                    bonuriZi++
                    "0\t$numarCurent\t"
                }
            }
            60 -> when {
                !fiscalDeschis -> "-111016\t"
                refuzaAnulareDupaPlata && platit > 0 -> "-111018\t"
                else -> { fiscalDeschis = false; bonuriAnulate++; suma = 0; platit = 0; "0\t" }
            }
            70 -> {
                val suma = Bani.parseazaDispozitiv(p.getOrElse(1) { "0.00" }.ifEmpty { "0.00" })
                when {
                    fiscalDeschis || nefiscalDeschis -> "-111015\t"
                    p[0] != "0" && p[0] != "1" -> "-111002\t"
                    suma > 0 && faraHartie -> "-100403\t"
                    p[0] == "1" && suma > numerarSertar -> "-111999\t" // cod inventat de simulator (necunoscut aplicației)
                    else -> {
                        if (suma > 0) {
                            if (p[0] == "0") { numerarSertar += suma; intrariZi += suma; miscariNumerar.add(suma) }
                            else { numerarSertar -= suma; iesiriZi += suma; miscariNumerar.add(-suma) }
                        }
                        "0\t${Bani.formatPret(numerarSertar)}\t${Bani.formatPret(intrariZi)}\t${Bani.formatPret(iesiriZi)}\t"
                    }
                }
            }
            62 -> "0\t27-12-26 10:15:00\t"
            64 -> "0\t$numarZ\t" + ultimulZ.joinToString("") { Bani.formatPret(it) + "\t" } + "27-12-26\t"
            69 -> when {
                fiscalDeschis || nefiscalDeschis -> "-111015\t"
                p[0] != "X" && p[0] != "Z" -> "-111002\t"
                else -> {
                    val numar = numarZ + 1
                    val raspuns = "0\t$numar\t" + totaluri.joinToString("") { Bani.formatPret(it) + "\t" } +
                        "0.00\t".repeat(8)
                    if (p[0] == "Z") {
                        numarZ = numar; ultimulZ = totaluri.copyOf(); totaluri.fill(0); platiZi.fill(0); bonuriZi = 0
                    }
                    raspuns
                }
            }
            110 -> when (p[0]) {
                "0", "" -> "0\t" + platiZi.joinToString("") { Bani.formatPret(it) + "\t" } + "0.00\t"
                "2" -> "0\t$bonuriZi\t${Bani.formatPret(totaluri.sum())}\t"
                else -> "-111002\t"
            }
            74 -> "0\t" + String(stare(), Charsets.ISO_8859_1) + "\t"
            76 -> "0\t${if (fiscalDeschis) 1 else 0}\t$numarCurent\t$articole\t${Bani.formatPret(suma)}\t${Bani.formatPret(platit)}\t"
            90 -> "0\tDP-25X\t264404\t01Feb21\t1200\tA1B2\t00000000\tDT123456\t02123456\t"
            else -> { comandaInvalida = true; "" }
        }
    }
}
