package ro.gelateriadamichele.casa

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Assert.fail
import org.junit.Test
import ro.gelateriadamichele.casa.datecs.BonInCurs
import ro.gelateriadamichele.casa.datecs.CasaDeMarcat
import ro.gelateriadamichele.casa.datecs.ConfigOperator
import ro.gelateriadamichele.casa.datecs.DialectX
import ro.gelateriadamichele.casa.datecs.EmitereBon
import ro.gelateriadamichele.casa.datecs.ExceptieDispozitiv
import ro.gelateriadamichele.casa.datecs.ExceptieLegatura
import ro.gelateriadamichele.casa.datecs.JurnalBon
import ro.gelateriadamichele.casa.datecs.LegaturaDatecs
import ro.gelateriadamichele.casa.datecs.RezultatBon
import ro.gelateriadamichele.casa.datecs.RezultatRecuperare
import ro.gelateriadamichele.casa.datecs.StadiuBon
import ro.gelateriadamichele.casa.datecs.TipRaport
import ro.gelateriadamichele.casa.nucleu.CerereBon
import ro.gelateriadamichele.casa.nucleu.LinieBon
import ro.gelateriadamichele.casa.nucleu.PlataBon

/** Jurnal în memorie care ține minte ce s-a confirmat ca emis. */
class JurnalDeTest : JurnalBon {
    var curent: BonInCurs? = null
    val emise = ArrayList<Pair<String, Long>>()
    val stadii = ArrayList<StadiuBon>()
    override fun citeste() = curent
    override fun salveaza(bon: BonInCurs) { curent = bon; stadii.add(bon.stadiu) }
    override fun sterge() { curent = null }
    override fun confirmaEmis(bon: BonInCurs, numarBon: Long) { emise.add(bon.cerere.uuid to numarBon); curent = null }
}

class EmitereBonTest {
    private val sim = SimulatorDp25(parola = "0000")
    private val jurnal = JurnalDeTest()
    private val cfg = ConfigOperator(codOperator = "1", parolaOperator = "0000", numarCasa = "1")

    private fun casa(config: ConfigOperator = cfg, timeout: Long = 120, incercari: Int = 3): CasaDeMarcat {
        val c = sim.conecteaza()
        return CasaDeMarcat(LegaturaDatecs(c.intrare, c.iesire, timeoutMs = timeout, incercari = incercari), DialectX(), config)
    }

    private fun cerere(uuid: String = "u-1", primit: Long? = null) = CerereBon(
        uuid = uuid,
        linii = listOf(
            LinieBon("1", "Înghețată 2 cupe", "B", 1250, 2000), // 25,00
            LinieBon("2", "Apă plată", "B", 750, 1000),         //  7,50
        ),
        plati = listOf(PlataBon("numerar", 3250, primit ?: 3250)),
    )

    @Test fun `bon reusit - 76, 48, 76, 49 x2, 51, 53, 56`() {
        val r = EmitereBon(casa(), jurnal).emite(cerere())
        assertEquals(RezultatBon.Emis(101, 0), r)
        assertEquals(listOf(76, 48, 76, 49, 49, 51, 53, 56), sim.cadrePrimite.map { it.second })
        assertEquals(1, sim.bonuriInchise.size)
        assertEquals(3250, sim.bonuriInchise[0].totalBani)
        assertEquals(listOf("u-1" to 101L), jurnal.emise)
        assertNull(jurnal.curent)
        assertEquals(listOf(StadiuBon.DESCHIS, StadiuBon.DESCHIS, StadiuBon.INCHIDERE_TRIMISA), jurnal.stadii)
    }

    @Test fun `numerar primit mai mult - aparatul intoarce restul`() {
        val r = EmitereBon(casa(), jurnal).emite(cerere(primit = 5000))
        assertEquals(RezultatBon.Emis(101, 1750), r)
        assertEquals(5000, sim.bonuriInchise[0].platitBani)
    }

    @Test fun `plata partiala - aparatul intoarce restul de plata (D)`() {
        val casa = casa()
        val d = DialectX()
        casa.cere(d.deschideBonFiscal(cfg))
        casa.cere(d.vanzare(cfg, "Cafea", "A", 900, 1000))
        val partial = d.rezultatPlata(casa.cere(d.plata(cfg, "card", 400)).campuri)
        assertEquals(500, partial.restDePlataBani); assertFalse(partial.achitatComplet)
        val final = d.rezultatPlata(casa.cere(d.plata(cfg, "numerar", 1000)).campuri)
        assertTrue(final.achitatComplet); assertEquals(500, final.restClientBani)
    }

    @Test fun `doua plati pe acelasi bon`() {
        val c = cerere().copy(plati = listOf(PlataBon("card", 2000), PlataBon("numerar", 1250)))
        assertEquals(RezultatBon.Emis(101, 0), EmitereBon(casa(), jurnal).emite(c))
        assertEquals(2, sim.numarExecutii(53))
    }

    @Test fun `eroare a aparatului la a doua linie - bonul este anulat si nimic nu e inregistrat`() {
        sim.programeazaEroare(49, 0, -111005)
        val r = EmitereBon(casa(), jurnal).emite(cerere()) as RezultatBon.Esuat
        assertEquals(true, r.bonAnulat)
        assertTrue(r.mesaj, r.mesaj.contains("TVA") && r.mesaj.contains("NU a fost emis") && r.mesaj.contains("anulat"))
        assertTrue(r.detaliu.contains("-111005"))
        assertEquals(1, sim.numarExecutii(60))
        assertEquals(1, sim.bonuriAnulate)
        assertEquals(0, sim.numarExecutii(56))
        assertTrue(sim.bonuriInchise.isEmpty())
        assertTrue(jurnal.emise.isEmpty())
        assertNull(jurnal.curent)
    }

    @Test fun `parola gresita - mesaj clar, niciun bon deschis`() {
        val r = EmitereBon(casa(cfg.copy(parolaOperator = "9999")), jurnal).emite(cerere()) as RezultatBon.Esuat
        assertTrue(r.mesaj.contains("Parola operatorului este greșită"))
        assertTrue(sim.bonuriInchise.isEmpty()); assertTrue(jurnal.emise.isEmpty())
    }

    @Test fun `parola necompletata - nu se trimite nimic la aparat`() {
        val r = EmitereBon(casa(cfg.copy(parolaOperator = "")), jurnal).emite(cerere()) as RezultatBon.Esuat
        assertTrue(r.mesaj.contains("nu este completată"))
        assertTrue(sim.cadrePrimite.isEmpty())
    }

    @Test fun `bon deja deschis pe aparat - se cere anularea lui, apoi merge`() {
        val casa = casa()
        casa.cere(DialectX().deschideBonFiscal(cfg))
        val emitere = EmitereBon(casa, jurnal)
        val r = emitere.emite(cerere()) as RezultatBon.Esuat
        assertTrue(r.bonDeschisDinainte)
        assertNull(jurnal.curent)
        casa.anuleazaBon()
        assertTrue(emitere.emite(cerere()) is RezultatBon.Emis)
        assertEquals(1, sim.bonuriInchise.size)
    }

    @Test fun `fara hartie - bonul nici nu este inceput`() {
        sim.faraHartie = true
        val r = EmitereBon(casa(), jurnal).emite(cerere()) as RezultatBon.Esuat
        assertTrue(r.mesaj.contains("hârtie"))
        assertEquals(0, sim.numarExecutii(48))
    }

    @Test fun `totalul aparatului difera de al aplicatiei - bonul este anulat`() {
        sim.eroareDeCalcul = 1
        val r = EmitereBon(casa(), jurnal).emite(cerere()) as RezultatBon.Esuat
        assertEquals(true, r.bonAnulat)
        assertTrue(r.mesaj.contains("32,52 lei") && r.mesaj.contains("32,50 lei"))
        assertEquals(0, sim.numarExecutii(53))
        assertTrue(sim.bonuriInchise.isEmpty())
    }

    @Test fun `raspuns pierdut o data la inchidere - retransmiterea il recupereaza, un singur bon`() {
        sim.raspunsuriPierdute[56] = 1
        val r = EmitereBon(casa(), jurnal).emite(cerere())
        assertEquals(RezultatBon.Emis(101, 0), r)
        assertEquals(1, sim.numarExecutii(56))
        assertEquals(1, sim.bonuriInchise.size)
    }

    @Test fun `raspuns pierdut definitiv dupa inchidere - necunoscut, apoi 76 confirma, fara dubla emitere`() {
        sim.raspunsuriPierdute[56] = 100
        val emitere = EmitereBon(casa(), jurnal)
        val r = emitere.emite(cerere())
        assertTrue(r is RezultatBon.Necunoscut)
        assertTrue(jurnal.emise.isEmpty())
        assertEquals(StadiuBon.INCHIDERE_TRIMISA, jurnal.curent!!.stadiu)

        // Cât timp situația e nelămurită, nu se poate emite alt bon.
        val alDoilea = emitere.emite(cerere("u-2")) as RezultatBon.Esuat
        assertTrue(alDoilea.mesaj.contains("nelămurit"))
        assertEquals(1, sim.numarExecutii(48))

        val rec = emitere.recupereaza() as RezultatRecuperare.Emis
        assertEquals(101, rec.numarBon)
        assertEquals(listOf("u-1" to 101L), jurnal.emise)
        assertEquals(1, sim.bonuriInchise.size)
        assertEquals(1, sim.numarExecutii(56))
        assertEquals(RezultatRecuperare.NimicDeFacut, emitere.recupereaza())
    }

    @Test fun `legatura rupta dupa ce aparatul a inchis bonul - recuperare pe o legatura noua`() {
        sim.rupeLegaturaDupa = 56
        val r = EmitereBon(casa(), jurnal).emite(cerere())
        assertTrue(r is RezultatBon.Necunoscut)
        assertNotNull(jurnal.curent)
        val rec = EmitereBon(casa(), jurnal).recupereaza() as RezultatRecuperare.Emis
        assertEquals(101, rec.numarBon)
        assertEquals(1, sim.bonuriInchise.size)
        assertEquals(1, jurnal.emise.size)
    }

    @Test fun `legatura rupta inainte ca inchiderea sa ajunga - bonul inca deschis este inchis o singura data`() {
        sim.rupeLegaturaInainteDe = 56
        assertTrue(EmitereBon(casa(), jurnal).emite(cerere()) is RezultatBon.Necunoscut)
        assertTrue(sim.bonuriInchise.isEmpty())
        val rec = EmitereBon(casa(), jurnal).recupereaza() as RezultatRecuperare.Emis
        assertEquals(101, rec.numarBon)
        assertEquals(1, sim.bonuriInchise.size)
        assertEquals(listOf("u-1" to 101L), jurnal.emise)
    }

    @Test fun `aparatul tot nu raspunde la recuperare - situatia ramane nelamurita`() {
        sim.rupeLegaturaDupa = 56
        assertTrue(EmitereBon(casa(), jurnal).emite(cerere()) is RezultatBon.Necunoscut)
        sim.cadreIgnorate = 100
        try { EmitereBon(casa(timeout = 40), jurnal).recupereaza(); fail() } catch (_: ExceptieLegatura) {}
        assertNotNull(jurnal.curent)
        assertTrue(jurnal.emise.isEmpty())
    }

    @Test fun `dupa recuperare aparatul arata alt bon - decide vanzatorul, nimic automat`() {
        sim.rupeLegaturaInainteDe = 56
        assertTrue(EmitereBon(casa(), jurnal).emite(cerere()) is RezultatBon.Necunoscut)
        // Între timp cineva a anulat bonul de la tastatură și a bătut altul.
        val manual = casa()
        manual.anuleazaBon()
        manual.cere(DialectX().deschideBonFiscal(cfg))
        manual.cere(DialectX().vanzare(cfg, "Altceva", "A", 500, 1000))
        manual.cere(DialectX().plata(cfg, "numerar", 500))
        manual.cere(DialectX().inchideBonFiscal())
        val emitere = EmitereBon(casa(), jurnal)
        val rec = emitere.recupereaza()
        assertTrue(rec is RezultatRecuperare.Nelamurit)
        assertTrue(jurnal.emise.isEmpty())
        emitere.confirmaManualNeemis()
        assertNull(jurnal.curent)
    }

    @Test fun `legatura rupta in mijlocul bonului - neemis, iar la reconectare bonul deschis este anulat`() {
        sim.rupeLegaturaDupa = 49
        val r = EmitereBon(casa(), jurnal).emite(cerere()) as RezultatBon.Esuat
        assertTrue(r.mesaj.contains("NU a fost emis"))
        assertEquals(StadiuBon.DESCHIS, jurnal.curent!!.stadiu)
        val rec = EmitereBon(casa(), jurnal).recupereaza()
        assertTrue(rec is RezultatRecuperare.Neemis)
        assertEquals(1, sim.bonuriAnulate)
        assertNull(jurnal.curent)
        assertTrue(sim.bonuriInchise.isEmpty()); assertTrue(jurnal.emise.isEmpty())
    }

    @Test fun `eroare la inchidere si anulare refuzata - vanzatorul afla ca bonul a ramas deschis`() {
        sim.programeazaEroare(56, -100403)
        sim.refuzaAnulareDupaPlata = true
        val r = EmitereBon(casa(), jurnal).emite(cerere()) as RezultatBon.Esuat
        assertEquals(false, r.bonAnulat)
        assertTrue(r.mesaj.contains("hârtie") && r.mesaj.contains("a rămas deschis"))
        assertTrue(jurnal.emise.isEmpty())
        assertEquals(StadiuBon.DESCHIS, jurnal.curent!!.stadiu)
    }

    @Test fun `denumirile pleaca fara diacritice, pretul cu 2 zecimale, cantitatea cu 3`() {
        val c = DialectX().vanzare(cfg, "Înghețată „Fistic” 2 cupe — porție mare, cu frișcă și topping", "B", 1250, 2000)
        assertEquals(49, c.cod)
        assertEquals("Inghetata \"Fistic\" 2 cupe - portie m\t2\t12.50\t2.000\t\t\t0\t", c.date)
        assertTrue(c.date.substringBefore('\t').length <= 36)
    }

    @Test fun `grupa de TVA fara cod stabilit opreste bonul inainte de aparat`() {
        val c = cerere().copy(linii = listOf(LinieBon("1", "X", "Z", 100, 1000)), plati = listOf(PlataBon("numerar", 100)))
        val r = EmitereBon(casa(), jurnal).emite(c) as RezultatBon.Esuat
        assertTrue(r.mesaj.contains("TVA"))
        assertTrue(sim.cadrePrimite.isEmpty())
    }

    @Test fun `codurile de TVA si de plata se pot schimba din setari`() {
        val altfel = cfg.copy(grupeTva = mapOf("A" to "5"), coduriPlata = mapOf("card" to "2"))
        assertEquals("X\t5\t1.00\t1.000\t\t\t0\t", DialectX().vanzare(altfel, "X", "a", 100, 1000).date)
        assertEquals("2\t10.00\t\t", DialectX().plata(altfel, "card", 1000).date)
        assertTrue(DialectX().deschideBonFiscal(altfel).sensibil)
        assertEquals("1\t0000\t1\t\t", DialectX().deschideBonFiscal(altfel).date)
    }

    @Test fun `bon nefiscal de proba - 38, 42, 39`() {
        casa().bonNefiscal(listOf("PROBĂ DE TIPĂRIRE", "Nu este bon fiscal"))
        assertEquals(listOf(38, 42, 42, 39), sim.cadrePrimite.map { it.second })
        assertEquals(listOf(listOf("PROBA DE TIPARIRE", "Nu este bon fiscal")), sim.bonuriNefiscale)
        assertTrue(sim.bonuriInchise.isEmpty())
    }

    @Test fun `diagnostic si stare`() {
        val casa = casa()
        val info = casa.diagnostic()
        assertEquals("DP-25X", info.nume); assertEquals("DT123456", info.serie)
        assertEquals("264404 01Feb21 1200", info.firmware); assertEquals("02123456", info.memorieFiscala)
        val stare = casa.stare()
        assertTrue(stare.fiscalizat); assertFalse(stare.bonFiscalDeschis); assertTrue(stare.blocante.isEmpty())
        assertEquals("27-12-26 10:15:00", casa.dataOra())
    }

    @Test fun `comanda necunoscuta de aparat - raspuns fara date, eroare din octetii de stare`() {
        try {
            casa().cere(ro.gelateriadamichele.casa.datecs.Comanda(33)); fail()
        } catch (e: ExceptieDispozitiv) {
            assertNull(e.cod)
            assertTrue(e.message!!.contains("nu cunoaște comanda"))
        }
    }

    @Test fun `plata mixta card plus numerar cu rest - cardul intai, restul vine de la numerar`() {
        val c = cerere().copy(plati = listOf(PlataBon("card", 2000), PlataBon("numerar", 1250, 5000)))
        assertEquals(RezultatBon.Emis(101, 3750), EmitereBon(casa(), jurnal).emite(c))
        assertEquals(2, sim.numarExecutii(53))
        val zi = casa().totaluriZi()
        assertEquals(1250L, zi.numerarBani); assertEquals(2000L, zi.cardBani)
        assertEquals(1, jurnal.emise.size)
    }

    @Test fun `intrare si iesire de numerar - comanda 70`() {
        val casa = casa()
        assertEquals(0L, casa.numerarInSertar().inSertarBani)
        val intrare = casa.miscareNumerar(20000)
        assertFalse(intrare.recuperat)
        assertEquals(20000L, intrare.rezultat.inSertarBani); assertEquals(20000L, intrare.rezultat.intrariBani)
        val iesire = casa.miscareNumerar(-5050)
        assertEquals(14950L, iesire.rezultat.inSertarBani); assertEquals(5050L, iesire.rezultat.iesiriBani)
        assertEquals(listOf(20000L, -5050L), sim.miscariNumerar)
    }

    @Test fun `iesire de numerar refuzata de aparat - eroare cu cod, nimic schimbat`() {
        val casa = casa()
        try {
            casa.miscareNumerar(-100); fail("trebuia să fie refuzată")
        } catch (e: ExceptieDispozitiv) {
            assertEquals(70, e.comanda); assertEquals(-111999, e.cod)
            assertTrue(e.message!!.isNotBlank())
        }
        assertTrue(sim.miscariNumerar.isEmpty())
    }

    @Test fun `raspuns pierdut la intrarea de numerar - aparatul confirma ca s-a facut, fara a doua operatiune`() {
        val casa = casa()
        sim.raspunsuriLasateInainte[70] = 1 // citirea de dinainte trece
        sim.raspunsuriPierdute[70] = 3      // toate încercările operațiunii rămân fără răspuns
        val r = casa.miscareNumerar(10000, pauzaMs = 10)
        assertTrue(r.recuperat)
        assertEquals(10000L, r.rezultat.intrariBani)
        assertEquals(listOf(10000L), sim.miscariNumerar)
    }

    @Test fun `operatiunea de numerar nu a ajuns la aparat - limpede nefacuta, se poate repeta`() {
        val casa = casa()
        sim.cadreLasateInainteDeIgnorare = 1 // citirea de dinainte ajunge
        sim.cadreIgnorate = 3                // cele 3 încercări ale operațiunii se pierd pe drum
        try {
            casa.miscareNumerar(10000, pauzaMs = 10); fail("trebuia să eșueze")
        } catch (e: ExceptieLegatura) {
            assertFalse(e.cerereTrimisa)
        }
        assertTrue(sim.miscariNumerar.isEmpty())
        assertEquals(10000L, casa.miscareNumerar(10000).rezultat.inSertarBani)
    }

    @Test fun `raport X si raport Z, cu incasarile zilei`() {
        val casa = casa()
        assertTrue(EmitereBon(casa, jurnal).emite(cerere(primit = 5000)) is RezultatBon.Emis)
        val zi = casa.totaluriZi()
        assertEquals(3250L, zi.numerarBani); assertEquals(0L, zi.cardBani); assertEquals(1, zi.bonuri)
        val x = casa.raport(TipRaport.X)
        assertEquals(42, x.numar); assertEquals(3250, x.totalBani); assertEquals(3250L, x.peGrupe["B"])
        val z = casa.raport(TipRaport.Z)
        assertEquals(42, z.numar); assertEquals(3250, z.totalBani)
        assertEquals(0, casa.raport(TipRaport.X).totalBani)
        val ultimul = casa.ultimulRaportZ()!!
        assertEquals(42, ultimul.numar); assertEquals(3250, ultimul.totalBani)
    }
}

class StareTest {
    private fun stare(vararg v: Int) = DialectX().decodeazaStare(ByteArray(8) { (0x80 or v.getOrElse(it) { 0 }).toByte() })

    @Test fun `stare curata`() {
        val s = stare(0, 0, 0, 0, 0x06, 0x1A)
        assertTrue(s.blocante.isEmpty()); assertTrue(s.avertismente.isEmpty()); assertEquals("Pregătită", s.rezumat)
    }

    @Test fun `fara hartie si capac deschis`() {
        val s = stare(0x40 or 0x20, 0, 0x01, 0, 0, 0x08)
        assertTrue(s.faraHartie); assertTrue(s.capacDeschis)
        assertEquals(2, s.blocante.size); assertTrue(s.blocante[0].contains("hârtie"))
    }

    @Test fun `bon fiscal deschis, bon nefiscal deschis, hartie pe terminate`() {
        val s = stare(0, 0, 0x08 or 0x20 or 0x02, 0, 0, 0x08)
        assertTrue(s.bonFiscalDeschis); assertTrue(s.bonNefiscalDeschis); assertTrue(s.hartiePeTerminate)
        assertTrue(s.blocante.isEmpty()); assertEquals(3, s.avertismente.size)
    }

    @Test fun `24 de ore, comanda nepermisa, sintaxa`() {
        val s = stare(0x20 or 0x01 or 0x02, 0x04 or 0x02 or 0x01, 0, 0, 0, 0x08)
        assertTrue(s.peste24Ore); assertTrue(s.comandaNepermisa); assertTrue(s.eroareSintaxa)
        assertTrue(s.comandaInvalida); assertTrue(s.depasire)
        assertTrue(s.blocante.single().contains("Raportul Z"))
        assertEquals(4, s.eroriComanda.size)
    }

    @Test fun `memorie fiscala si jurnal electronic`() {
        val s = stare(0, 0, 0x04 or 0x10, 0, 0x40 or 0x10 or 0x08, 0)
        assertTrue(s.jurnalPlin); assertTrue(s.jurnalAproapePlin)
        assertTrue(s.memorieFiscalaPlina); assertTrue(s.memorieFiscalaDefecta); assertTrue(s.memorieFiscalaAproapePlina)
        assertFalse(s.fiscalizat)
        assertEquals(4, s.blocante.size)
    }

    @Test fun `mesaje de eroare in romana`() {
        val d = DialectX()
        assertTrue(d.mesajEroare(-102002).contains("Parola operatorului"))
        assertTrue(d.mesajEroare(-100403).contains("hârtie"))
        assertTrue(d.mesajEroare(-111024).contains("Raportul Z"))
        assertTrue(d.mesajEroare(-111015).contains("deja deschis"))
        assertTrue(d.mesajEroare(-105017).contains("jurnalul electronic"))
        assertTrue(d.mesajEroare(-999999).contains("eroare"))
    }
}
