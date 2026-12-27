package ro.gelateriadamichele.casa

import org.junit.Assert.assertArrayEquals
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Assert.fail
import org.junit.Test
import ro.gelateriadamichele.casa.datecs.Cadru
import ro.gelateriadamichele.casa.datecs.CadruInvalid
import ro.gelateriadamichele.casa.datecs.ExceptieLegatura
import ro.gelateriadamichele.casa.datecs.LegaturaDatecs

class CadruTest {
    private fun octeti(vararg v: Int) = ByteArray(v.size) { v[it].toByte() }

    @Test fun `exemplul din manual - 1AE3h devine 31 3A 3E 33`() {
        assertArrayEquals(octeti(0x31, 0x3A, 0x3E, 0x33), Cadru.codificaCuvant(0x1AE3))
        assertEquals(0x1AE3, Cadru.decodificaCuvant(octeti(0x31, 0x3A, 0x3E, 0x33)))
    }

    @Test fun `cuvintele extreme`() {
        assertArrayEquals(octeti(0x30, 0x30, 0x30, 0x30), Cadru.codificaCuvant(0))
        assertArrayEquals(octeti(0x3F, 0x3F, 0x3F, 0x3F), Cadru.codificaCuvant(0xFFFF))
    }

    @Test fun `cerere fara date - comanda 74`() {
        // LEN = 4 (LEN) + 1 (SEQ) + 4 (CMD) + 1 (05) = 10 → 10 + 20h = 2Ah
        // BCC = 30+30+32+3A + 20 + 30+30+34+3A + 05 = 01BFh
        val asteptat = octeti(
            0x01, 0x30, 0x30, 0x32, 0x3A, 0x20, 0x30, 0x30, 0x34, 0x3A, 0x05, 0x30, 0x31, 0x3B, 0x3F, 0x03,
        )
        assertArrayEquals(asteptat, Cadru.construiesteCerere(0x20, 74, ByteArray(0)))
    }

    @Test fun `LEN numara octetii de dupa 01 pana la 05 inclusiv plus 20h`() {
        val date = "X\t".toByteArray()
        val cadru = Cadru.construiesteCerere(0x33, 69, date)
        assertEquals(10 + date.size + 0x20, Cadru.decodificaCuvant(cadru, 1))
        assertEquals(1 + 10 + date.size + 4 + 1, cadru.size)
        assertEquals(0x05, cadru[cadru.size - 6].toInt())
        assertEquals(0x03, cadru[cadru.size - 1].toInt())
    }

    @Test fun `BCC este suma octetilor de dupa 01 pana la 05 inclusiv`() {
        val cadru = Cadru.construiesteCerere(0xFF, 49, "Inghetata\t1\t7.50\t2.000\t\t\t0\t".toByteArray())
        var suma = 0
        for (i in 1..cadru.size - 6) suma += cadru[i].toInt() and 0xFF
        assertEquals(suma and 0xFFFF, Cadru.decodificaCuvant(cadru, cadru.size - 5))
    }

    @Test fun `raspunsul se despacheteaza cu date si 8 octeti de stare`() {
        val stare = octeti(0x80, 0x80, 0x88, 0x80, 0x86, 0x9A, 0x80, 0x80)
        val cadru = Cadru.construiesteRaspuns(0x41, 48, "0\t123\t".toByteArray(), stare)
        val c = Cadru.despacheteaza(cadru, raspuns = true)
        assertEquals(0x41, c.seq)
        assertEquals(48, c.comanda)
        assertEquals("0\t123\t", String(c.date))
        assertArrayEquals(stare, c.stare)
    }

    @Test fun `cererea se despacheteaza la loc`() {
        val c = Cadru.despacheteaza(Cadru.construiesteCerere(0x7E, 255, "abc\t".toByteArray()), raspuns = false)
        assertEquals(0x7E, c.seq); assertEquals(255, c.comanda); assertEquals("abc\t", String(c.date))
    }

    @Test fun `suma de control gresita este respinsa`() {
        val cadru = Cadru.construiesteRaspuns(0x20, 74, "0\t".toByteArray(), ByteArray(8) { 0x80.toByte() })
        cadru[12] = (cadru[12] + 1).toByte()
        try { Cadru.despacheteaza(cadru, raspuns = true); fail("trebuia respins") } catch (e: CadruInvalid) {
            assertTrue(e.message!!.contains("control"))
        }
    }

    @Test fun `LEN gresit si cadru trunchiat sunt respinse`() {
        val cadru = Cadru.construiesteCerere(0x20, 74, ByteArray(0))
        try { Cadru.despacheteaza(cadru.copyOf(cadru.size - 1), raspuns = false); fail() } catch (_: CadruInvalid) {}
        val stricat = cadru.copyOf(); stricat[4] = 0x3B
        try { Cadru.despacheteaza(stricat, raspuns = false); fail() } catch (_: CadruInvalid) {}
        val cifraRea = cadru.copyOf(); cifraRea[2] = 0x41
        try { Cadru.despacheteaza(cifraRea, raspuns = false); fail() } catch (_: CadruInvalid) {}
    }

    @Test fun `SEQ merge de la 20h la FFh si o ia de la capat`() {
        assertEquals(0x21, Cadru.secventaUrmatoare(0x20))
        assertEquals(0xFF, Cadru.secventaUrmatoare(0xFE))
        assertEquals(0x20, Cadru.secventaUrmatoare(0xFF))
        var s = 0x20
        repeat(224) { s = Cadru.secventaUrmatoare(s) }
        assertEquals(0x20, s)
    }

    @Test(expected = IllegalArgumentException::class)
    fun `datele prea lungi nu incap intr-un cadru`() {
        Cadru.construiesteCerere(0x20, 42, ByteArray(Cadru.DATE_MAX + 1) { 0x41 })
    }
}

class LegaturaTest {
    private val sim = SimulatorDp25()
    private fun legatura(timeout: Long = 150, incercari: Int = 4): LegaturaDatecs {
        val c = sim.conecteaza()
        return LegaturaDatecs(c.intrare, c.iesire, timeoutMs = timeout, incercari = incercari)
    }

    private fun text(r: LegaturaDatecs.Raspuns) = String(r.date, Charsets.ISO_8859_1)

    @Test fun `comanda simpla primeste raspuns`() {
        val l = legatura()
        val r = l.executa(90, "1\t".toByteArray())
        assertTrue(text(r).startsWith("0\tDP-25X\t"))
        assertEquals(8, r.stare.size)
        assertEquals(listOf(0x20 to 90), sim.cadrePrimite)
    }

    @Test fun `NAK - se retrimite acelasi cadru cu acelasi SEQ`() {
        sim.nakUrmatoarele = 2
        val l = legatura()
        val r = l.executa(76, ByteArray(0))
        assertTrue(text(r).startsWith("0\t0\t"))
        assertEquals(listOf(0x20 to 76, 0x20 to 76, 0x20 to 76), sim.cadrePrimite)
        assertEquals(1, sim.numarExecutii(76))
        assertTrue(l.jurnal.continut().any { it.text.contains("NAK") })
    }

    @Test fun `SYN - asteptam cat timp aparatul lucreaza, fara retransmitere`() {
        sim.synInainteDeRaspuns = 12
        sim.pauzaSynMs = 60
        val l = legatura(timeout = 150)
        val start = System.currentTimeMillis()
        val r = l.executa(69, "X\t".toByteArray())
        assertTrue("a durat mai mult decât timeout-ul", System.currentTimeMillis() - start > 500)
        assertTrue(text(r).startsWith("0\t42\t"))
        assertEquals(1, sim.cadrePrimite.size)
    }

    @Test fun `timeout - cadrul pierdut se retrimite cu acelasi SEQ`() {
        sim.cadreIgnorate = 1
        val l = legatura()
        l.executa(74, ByteArray(0))
        assertEquals(listOf(0x20 to 74, 0x20 to 74), sim.cadrePrimite)
        assertEquals(1, sim.numarExecutii(74))
    }

    @Test fun `raspuns pierdut - retransmiterea nu executa comanda a doua oara`() {
        sim.raspunsuriPierdute[38] = 1
        val l = legatura()
        val r = l.executa(38, ByteArray(0))
        assertEquals("0\t101\t", text(r))
        assertEquals(2, sim.cadrePrimite.size)
        assertEquals(1, sim.numarExecutii(38))
    }

    @Test fun `raspuns cu suma de control stricata - se cere din nou`() {
        sim.raspunsuriStricate = 1
        val l = legatura()
        val r = l.executa(76, ByteArray(0))
        assertTrue(text(r).startsWith("0\t"))
        assertEquals(1, sim.numarExecutii(76))
        assertEquals(2, sim.cadrePrimite.size)
    }

    @Test fun `aparatul tace - eroare de legatura dupa numarul stabilit de incercari`() {
        sim.cadreIgnorate = 100
        val l = legatura(timeout = 60, incercari = 3)
        try {
            l.executa(74, ByteArray(0)); fail("trebuia să eșueze")
        } catch (e: ExceptieLegatura) {
            assertTrue(e.cerereTrimisa)
        }
        assertEquals(3, sim.cadrePrimite.size)
        assertTrue(sim.cadrePrimite.all { it.first == 0x20 })
    }

    @Test fun `legatura rupta - eroare clara, apoi legatura ramane inchisa`() {
        sim.rupeLegaturaInainteDe = 74
        val l = legatura()
        try { l.executa(74, ByteArray(0)); fail() } catch (e: ExceptieLegatura) { assertTrue(e.cerereTrimisa) }
        assertTrue(l.esteInchisa)
        try { l.executa(74, ByteArray(0)); fail() } catch (e: ExceptieLegatura) { assertFalse(e.cerereTrimisa) }
    }

    @Test fun `SEQ trece de la FFh la 20h pe fir`() {
        val l = legatura()
        l.seteazaSecventa(0xFD)
        repeat(4) { l.executa(74, ByteArray(0)) }
        assertEquals(listOf(0xFE, 0xFF, 0x20, 0x21), sim.cadrePrimite.map { it.first })
    }

    @Test fun `SEQ creste la fiecare comanda noua`() {
        val l = legatura()
        l.executa(74, ByteArray(0)); l.executa(76, ByteArray(0)); l.executa(62, ByteArray(0))
        assertEquals(listOf(0x20 to 74, 0x21 to 76, 0x22 to 62), sim.cadrePrimite)
    }

    @Test fun `jurnalul hex nu contine datele comenzilor sensibile`() {
        val l = legatura()
        l.executa(48, "1\t0000\t1\t\t".toByteArray(), sensibil = true)
        val trimise = l.jurnal.continut().filter { it.directie.startsWith("→") }
        assertEquals(1, trimise.size)
        assertTrue(trimise[0].text.contains("date ascunse"))
        assertFalse("parola 0000 nu trebuie să apară în hex", trimise[0].text.contains("30 30 30 30 09"))
        l.executa(76, ByteArray(0))
        assertTrue(l.jurnal.continut().last { it.directie.startsWith("→") }.text.startsWith("01 30 30 32 3A 21"))
    }
}
