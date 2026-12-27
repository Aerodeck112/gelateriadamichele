package ro.gelateriadamichele.casa

import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Assert.fail
import org.junit.Test
import ro.gelateriadamichele.casa.datecs.BonInCurs
import ro.gelateriadamichele.casa.datecs.RezultatRaport
import ro.gelateriadamichele.casa.datecs.StadiuBon
import ro.gelateriadamichele.casa.nucleu.Bani
import ro.gelateriadamichele.casa.nucleu.CerereBon
import ro.gelateriadamichele.casa.nucleu.Cos
import ro.gelateriadamichele.casa.nucleu.LinieBon
import ro.gelateriadamichele.casa.nucleu.PlataBon
import ro.gelateriadamichele.casa.nucleu.Produs
import ro.gelateriadamichele.casa.nucleu.Transliterare
import ro.gelateriadamichele.casa.nucleu.Vanzare
import ro.gelateriadamichele.casa.server.ClientApi
import ro.gelateriadamichele.casa.server.CoadaTrimitere
import ro.gelateriadamichele.casa.server.Contract
import ro.gelateriadamichele.casa.server.ElementCoada
import ro.gelateriadamichele.casa.server.RezultatTrimitere
import ro.gelateriadamichele.casa.server.StocareCoada

class BaniTest {
    @Test fun `pret cu doua zecimale si punct`() {
        assertEquals("0.00", Bani.formatPret(0))
        assertEquals("0.05", Bani.formatPret(5))
        assertEquals("12.50", Bani.formatPret(1250))
        assertEquals("9999999.99", Bani.formatPret(999999999))
        assertEquals("-3.07", Bani.formatPret(-307))
    }

    @Test fun `cantitate cu trei zecimale`() {
        assertEquals("1.000", Bani.formatCantitate(1000))
        assertEquals("0.250", Bani.formatCantitate(250))
        assertEquals("12.005", Bani.formatCantitate(12005))
    }

    @Test fun `afisare pe ecran`() {
        assertEquals("12,50 lei", Bani.afiseaza(1250))
        assertEquals("2", Bani.afiseazaCantitate(2000))
        assertEquals("0,5", Bani.afiseazaCantitate(500))
    }

    @Test fun `suma tastata de vanzator`() {
        assertEquals(5000L, Bani.parseazaSuma("50"))
        assertEquals(1250L, Bani.parseazaSuma("12,5"))
        assertEquals(1205L, Bani.parseazaSuma(" 12.05 "))
        assertEquals(1200L, Bani.parseazaSuma("12."))
        assertNull(Bani.parseazaSuma("12,345"))
        assertNull(Bani.parseazaSuma("abc"))
        assertNull(Bani.parseazaSuma(""))
        assertNull(Bani.parseazaSuma("-5"))
    }

    @Test fun `sume din raspunsul aparatului`() {
        assertEquals(1250L, Bani.parseazaDispozitiv("12.50"))
        assertEquals(0L, Bani.parseazaDispozitiv("0.00"))
        assertEquals(1250L, Bani.parseazaDispozitiv("12.5"))
        assertEquals(1200L, Bani.parseazaDispozitiv("12"))
        assertEquals(-100L, Bani.parseazaDispozitiv("-1.00"))
        try { Bani.parseazaDispozitiv("abc"); fail() } catch (_: NumberFormatException) {}
    }

    @Test fun `valoarea liniei se rotunjeste la ban`() {
        assertEquals(2500L, Bani.valoareLinie(1250, 2000))
        assertEquals(333L, Bani.valoareLinie(999, 333))   // 332,667 → 333
        assertEquals(1L, Bani.valoareLinie(1, 500))       // 0,5 → 1
        assertEquals(0L, Bani.valoareLinie(1, 499))
    }

    @Test fun `cosul aduna, scade si pastreaza pretul liniei`() {
        val cos = Cos()
        val cupa = Produs("1", "Cupă", 700, "B", "Înghețată", null)
        cos.adauga(cupa); cos.adauga(cupa); cos.adauga(Produs("2", "Apă", 500, "B", "Băuturi", "#112233"))
        assertEquals(1900L, cos.totalBani); assertEquals(3L, cos.numarArticole)
        cos.adauga(cupa.copy(pretBani = 900)) // preț schimbat în catalog: linia rămâne la 7,00
        assertEquals(2600L, cos.totalBani)
        cos.minus("2"); assertEquals(1, cos.continut.size)
        cos.plus("1"); cos.minus("1"); cos.sterge("1"); assertTrue(cos.esteGol)
    }
}

class TransliterareTest {
    @Test fun `diacriticele romanesti cu virgula si cu sedila`() {
        assertEquals("Inghetata cu frisca si tuica", Transliterare.inAscii("Înghețată cu frișcă și țuică"))
        assertEquals("SOSETE TARI ASA", Transliterare.inAscii("ŞOŞETE ŢĂRI AŞA"))
        assertEquals("AAISTaaist", Transliterare.inAscii("ĂÂÎȘȚăâîșț"))
    }

    @Test fun `ghilimele, linii, alte limbi si simboluri`() {
        assertEquals("\"Fistic\" - 100% natural...", Transliterare.inAscii("„Fistic” – 100% natural…"))
        assertEquals("Creme brulee Koln", Transliterare.inAscii("Crème brûlée Köln"))
        assertEquals("5 EUR ?", Transliterare.inAscii("5 € \u2603"))
    }

    @Test fun `caracterele de control devin spatii, fara TAB in rezultat`() {
        val r = Transliterare.inAscii("Cafea\t mare\n\r dublă ")
        assertEquals("Cafea mare dubla", r)
        assertTrue(r.all { it.code in 0x20..0x7E })
    }

    @Test fun `lungimea este limitata`() {
        assertEquals("Inghetata", Transliterare.inAscii("Înghețată artizanală", 9))
        assertEquals("Cupa", Transliterare.inAscii("Cupă mare", 5))
        assertEquals("", Transliterare.inAscii("   "))
    }
}

/** Stocare în memorie, cu aceleași reguli ca tabela SQLite. */
class StocareInMemorie : StocareCoada {
    val elemente = LinkedHashMap<String, ElementCoada>()
    override fun adauga(element: ElementCoada): Boolean {
        if (elemente.containsKey(element.uuid)) return false
        elemente[element.uuid] = element; return true
    }
    override fun scadente(acum: Long) =
        elemente.values.filter { it.trimisLa == null && it.urmatoareaIncercare <= acum }.sortedBy { it.creatLa }
    override fun marcheazaTrimis(uuid: String, la: Long) { elemente[uuid] = elemente[uuid]!!.copy(trimisLa = la) }
    override fun marcheazaEsec(uuid: String, eroare: String, urmatoareaIncercare: Long, respins: Boolean) {
        val e = elemente[uuid]!!
        elemente[uuid] = e.copy(incercari = e.incercari + 1, ultimaEroare = eroare, urmatoareaIncercare = urmatoareaIncercare, respins = respins)
    }
    override fun numarNetrimise(tip: String?) = elemente.values.count { it.trimisLa == null && (tip == null || it.tip == tip) }
}

class CoadaTest {
    private val stocare = StocareInMemorie()
    private var acum = 1_000_000L
    private val trimise = ArrayList<String>()
    private var raspuns: (ElementCoada) -> RezultatTrimitere = { RezultatTrimitere.Acceptat }
    private val coada = CoadaTrimitere(stocare, { e -> trimise.add(e.uuid); raspuns(e) }, { acum })

    @Test fun `aceeasi vanzare adaugata de doua ori ramane o singura data`() {
        assertTrue(coada.adauga("a", ElementCoada.TIP_VANZARE, "{\"v\":1}"))
        assertFalse(coada.adauga("a", ElementCoada.TIP_VANZARE, "{\"v\":2}"))
        assertEquals(1, stocare.numarNetrimise())
        assertEquals("{\"v\":1}", stocare.elemente["a"]!!.payload)
    }

    @Test fun `trimitere reusita - coada se goleste si nu se retrimite`() {
        coada.adauga("a", ElementCoada.TIP_VANZARE, "{}"); acum += 1
        coada.adauga("b", ElementCoada.TIP_RAPORT_Z, "{}")
        val r = coada.proceseaza()
        assertEquals(2, r.trimise); assertEquals(0, r.ramase)
        assertEquals(listOf("a", "b"), trimise)
        coada.proceseaza()
        assertEquals(2, trimise.size)
        // Vânzarea trimisă rămâne în stocare (uuid-ul ei nu mai poate fi adăugat din nou).
        assertFalse(coada.adauga("a", ElementCoada.TIP_VANZARE, "{}"))
        assertEquals(0, stocare.numarNetrimise())
    }

    @Test fun `retea cazuta - nimic nu se pierde, pauzele cresc, ordinea se pastreaza`() {
        coada.adauga("a", ElementCoada.TIP_VANZARE, "{}"); acum += 1
        coada.adauga("b", ElementCoada.TIP_VANZARE, "{}")
        raspuns = { RezultatTrimitere.Temporar("fără internet") }
        val r1 = coada.proceseaza()
        assertEquals(0, r1.trimise); assertEquals(2, r1.ramase); assertEquals("fără internet", r1.ultimaEroare)
        assertEquals(listOf("a"), trimise) // s-a oprit la prima eroare de rețea
        // „a” așteaptă pauza; „b” (neîncercată încă) lovește și ea eroarea de rețea.
        coada.proceseaza(); assertEquals(listOf("a", "b"), trimise)
        coada.proceseaza(); assertEquals(2, trimise.size)
        acum += 15_000
        coada.proceseaza(); assertEquals(listOf("a", "b", "a"), trimise)
        assertEquals(2, stocare.elemente["a"]!!.incercari)
        acum += 60_000
        raspuns = { RezultatTrimitere.Acceptat }
        val r = coada.proceseaza()
        assertEquals(2, r.trimise); assertEquals(0, r.ramase)
        assertEquals(listOf("a", "b"), trimise.takeLast(2))
    }

    @Test fun `pauzele de reincercare - 15 s, dublare, cel mult 15 minute`() {
        assertEquals(15_000L, CoadaTrimitere.pauza(0))
        assertEquals(30_000L, CoadaTrimitere.pauza(1))
        assertEquals(240_000L, CoadaTrimitere.pauza(4))
        assertEquals(900_000L, CoadaTrimitere.pauza(6))
        assertEquals(900_000L, CoadaTrimitere.pauza(500))
    }

    @Test fun `vanzare respinsa de server - ramane in coada, marcata, celelalte trec`() {
        coada.adauga("rea", ElementCoada.TIP_VANZARE, "{}"); acum += 1
        coada.adauga("buna", ElementCoada.TIP_VANZARE, "{}")
        raspuns = { if (it.uuid == "rea") RezultatTrimitere.Respins("409 (de verificat manual): uuid refolosit") else RezultatTrimitere.Acceptat }
        val r = coada.proceseaza()
        assertEquals(1, r.trimise); assertEquals(1, r.ramase)
        assertTrue(stocare.elemente["rea"]!!.respins)
        assertTrue(stocare.elemente["rea"]!!.ultimaEroare!!.startsWith("409"))
        acum += CoadaTrimitere.PAUZA_RESPINS_MS
        raspuns = { RezultatTrimitere.Acceptat }
        assertEquals(1, coada.proceseaza().trimise)
        assertEquals(0, stocare.numarNetrimise())
    }

    @Test fun `dispozitiv revocat - trimiterea se opreste, vanzarile raman`() {
        coada.adauga("a", ElementCoada.TIP_VANZARE, "{}")
        raspuns = { RezultatTrimitere.Revocat }
        val r = coada.proceseaza()
        assertTrue(r.revocat); assertEquals(1, r.ramase)
    }

    @Test fun `token nerecunoscut - trimiterea se opreste, vanzarile raman`() {
        coada.adauga("a", ElementCoada.TIP_VANZARE, "{}")
        raspuns = { RezultatTrimitere.Neautorizat }
        val r = coada.proceseaza()
        assertTrue(r.neautorizat); assertFalse(r.revocat); assertEquals(1, r.ramase)
    }

    @Test fun `exceptie la trimitere - tratata ca eroare temporara`() {
        coada.adauga("a", ElementCoada.TIP_VANZARE, "{}")
        raspuns = { throw IllegalStateException("bum") }
        assertEquals(1, coada.proceseaza().ramase)
        assertEquals("bum", stocare.elemente["a"]!!.ultimaEroare)
    }
}

class ContractTest {
    private val linii = listOf(LinieBon("101", "Cupă", "B", 700, 2000), LinieBon("9", "Apă", "A", 500, 1000))

    @Test fun `vanzarea are forma din contract`() {
        val v = Vanzare("11111111-2222-3333-4444-555555555555", "0000101", "2026-12-27T14:03:11+02:00", linii,
            listOf(PlataBon("numerar", 1900, 2000)), 1900)
        val j = Contract.vanzare(v)
        assertEquals(setOf("uuid", "numar_bon", "emis_la", "linii", "plati", "total_bani"), j.keys().asSequence().toSet())
        assertEquals("0000101", j.get("numar_bon")); assertEquals(1900, j.getInt("total_bani"))
        val l = j.getJSONArray("linii").getJSONObject(0)
        assertEquals(setOf("plu", "cantitate", "pret_unitar_bani"), l.keys().asSequence().toSet())
        assertEquals("101", l.get("plu"))
        assertEquals("2.000", l.getString("cantitate")); assertEquals(700, l.getInt("pret_unitar_bani"))
        val p = j.getJSONArray("plati").getJSONObject(0)
        assertEquals(setOf("cod", "suma_bani"), p.keys().asSequence().toSet())
        assertEquals(1900, p.getInt("suma_bani")) // suma care stinge bonul, nu banii primiți
    }

    @Test fun `raportul Z are forma din contract`() {
        val j = Contract.raportZ(RezultatRaport(42, linkedMapOf("A" to 500L, "B" to 1400L, "C" to 0L), emptyMap()), "2026-12-27", 3)
        assertEquals(42, j.getInt("numar_z")); assertEquals("2026-12-27", j.getString("data"))
        assertEquals(1900, j.getInt("total_bani")); assertEquals(3, j.getInt("bonuri"))
        assertEquals(2, j.getJSONArray("pe_grupe").length())
        assertEquals("B", j.getJSONArray("pe_grupe").getJSONObject(1).getString("grupa_tva"))
        assertFalse(j.has("numerar_bani")); assertFalse(j.has("card_bani"))
        val cuPlati = Contract.raportZ(RezultatRaport(42, mapOf("B" to 1900L, "H" to 5L), emptyMap()), "2026-12-27", 3, 1200, 700)
        assertEquals(1200, cuPlati.getInt("numerar_bani")); assertEquals(700, cuPlati.getInt("card_bani"))
        assertEquals(1, cuPlati.getJSONArray("pe_grupe").length()) // serverul acceptă doar A–G
    }

    @Test fun `catalogul se citeste, cu categorie si culoare lipsa`() {
        val c = Contract.catalog(JSONObject("""
            {"versiune":"9eed0bd1e3a082a2","casa":{"id":1,"nume":"DP25-0001"},"locatie":{"id":2,"nume":"Piața Teatrului"},
             "produse":[{"plu":"101","nume":"Cupă","pret_bani":700,"grupa_tva":"b","categorie":"Înghețată","culoare":"#C9A227"},
                        {"plu":"2","nume":"Apă","pret_bani":500,"grupa_tva":"A","categorie":"Băuturi","culoare":null},
                        {"plu":"3","nume":"Con","pret_bani":100,"grupa_tva":"B","categorie":null,"culoare":"rosu"}],
             "plati":[{"cod":"numerar","nume":"Numerar"},{"cod":"card","nume":"Card"}]}"""))
        assertEquals("9eed0bd1e3a082a2", c.versiune); assertEquals("DP25-0001", c.casa); assertEquals("Piața Teatrului", c.locatie)
        assertEquals(listOf("Înghețată", "Băuturi", "Produse"), c.categorii)
        assertEquals("101", c.produse[0].plu)
        assertEquals("B", c.produse[0].grupaTva); assertEquals("#C9A227", c.produse[0].culoare)
        assertNull(c.produse[1].culoare); assertNull(c.produse[2].culoare)
        assertEquals(listOf("numerar", "card"), c.plati.map { it.cod })
    }

    @Test fun `activarea si pulsul`() {
        val cerere = Contract.cerereActivare("12345678", "Tableta Centru", "Xiaomi Pad", "1.0.0")
        assertEquals(setOf("cod", "nume", "model", "versiune_app"), cerere.keys().asSequence().toSet())
        val a = Contract.activare(JSONObject("""{"token":"t0k","dispozitiv":{"id":5,"nume":"T1"},"casa":{"id":2,"nume":"DP25-0002"},"locatie":{"id":3,"nume":"Parc"}}"""))
        assertEquals("t0k", a.token); assertEquals(5L, a.dispozitivId); assertEquals("DP25-0002", a.casaNume); assertEquals("Parc", a.locatieNume)
        val puls = Contract.puls("1.0.0", true, "Pregătită", 87)
        assertTrue(puls.getJSONObject("imprimanta").getBoolean("conectata")); assertEquals(87, puls.getInt("baterie"))
        assertTrue(Contract.puls("1.0.0", false, "", null).isNull("baterie"))
        val r = Contract.raspunsPuls(JSONObject("""{"catalog_versiune":"9eed","revocat":false,"ora_server":"2027-01-15T12:31:02+02:00","aplicatie":{"versiune":"1.0.1","sha256":"ab","url":"https://x/a.apk"}}"""))
        assertEquals("9eed", r.catalogVersiune); assertFalse(r.revocat)
        assertEquals("1.0.1", r.aplicatie!!.versiune); assertEquals("2027-01-15T12:31:02+02:00", r.oraServer)
        val gol = Contract.raspunsPuls(JSONObject("""{"catalog_versiune":null,"aplicatie":null}"""))
        assertNull(gol.catalogVersiune); assertNull(gol.aplicatie)
    }

    @Test fun `bonul in lucru se salveaza si se citeste la fel`() {
        val bon = BonInCurs(CerereBon("u", linii, listOf(PlataBon("numerar", 1900, 5000))), StadiuBon.INCHIDERE_TRIMISA, 100, 101, 3100)
        assertEquals(bon, Contract.bonInCurs(JSONObject(Contract.bonInCurs(bon).toString())))
        val faraNumere = bon.copy(numarInainte = null, numarAsteptat = null, stadiu = StadiuBon.DESCHIS)
        assertEquals(faraNumere, Contract.bonInCurs(JSONObject(Contract.bonInCurs(faraNumere).toString())))
    }

    @Test fun `adresa serverului - doar https, http numai local in build de test`() {
        assertEquals("https://gelateria.example", ClientApi.normalizeazaServer(" gelateria.example/ ", false))
        assertEquals("https://gelateria.example/sub", ClientApi.normalizeazaServer("https://gelateria.example/sub/", false))
        assertEquals("http://10.0.2.2:8000", ClientApi.normalizeazaServer("http://10.0.2.2:8000", true))
        for (rea in listOf("http://gelateria.example", "http://10.0.2.2:8000", "ftp://x.ro", "", "https://u:p@x.ro", "https://x.ro/?a=1")) {
            try { ClientApi.normalizeazaServer(rea, false); fail("trebuia respinsă: $rea") } catch (_: IllegalArgumentException) {}
        }
        try { ClientApi.normalizeazaServer("http://gelateria.example", true); fail() } catch (_: IllegalArgumentException) {}
    }
}
