package ro.gelateriadamichele.casa

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test
import ro.gelateriadamichele.casa.server.AplicatieServer
import ro.gelateriadamichele.casa.server.LogicaActualizare
import ro.gelateriadamichele.casa.server.LogicaActualizare.Decizie
import ro.gelateriadamichele.casa.server.LogicaActualizare.Verificare

class ActualizareTest {
    private val sha = "ab".repeat(32)
    private val alt = "cd".repeat(32)
    private val server = "https://casa.exemplu.ro"
    private fun pachet(versiune: String = "1.1.0", suma: String = sha, url: String = "$server/aplicatie/gdm-casa.apk") =
        AplicatieServer(versiune, suma, url)

    private fun puls(
        peServer: AplicatieServer? = pachet(), instalata: String = "1.0.0", shaInstalat: String? = alt,
        proprietar: Boolean = true, respins: String? = null, adresa: String = server,
    ) = LogicaActualizare.laPuls(instalata, shaInstalat, peServer, adresa, proprietar, respins)

    @Test fun `versiune diferita pe server, proprietar - se descarca`() {
        assertEquals(Decizie.Descarca, puls())
    }

    @Test fun `niciun pachet pe server sau aceeasi versiune - nimic`() {
        assertTrue(puls(peServer = null) is Decizie.Nimic)
        assertTrue(puls(peServer = pachet(versiune = "1.0.0")) is Decizie.Nimic)
        assertTrue(puls(peServer = pachet(versiune = " 1.0.0 ")) is Decizie.Nimic)
    }

    @Test fun `pachetul de pe server este chiar cel instalat - nimic, chiar daca numele versiunii difera`() {
        assertTrue(puls(shaInstalat = sha.uppercase()) is Decizie.Nimic)
    }

    @Test fun `fara drept de proprietar - doar se anunta`() {
        assertEquals(Decizie.Anunta, puls(proprietar = false))
    }

    @Test fun `suma SHA-256 lipsa sau stricata - nimic`() {
        assertTrue(puls(peServer = pachet(suma = "")) is Decizie.Nimic)
        assertTrue(puls(peServer = pachet(suma = "xyz")) is Decizie.Nimic)
        assertTrue(puls(peServer = pachet(suma = sha.dropLast(1))) is Decizie.Nimic)
        assertTrue(puls(peServer = pachet(suma = sha.dropLast(1)), proprietar = false) is Decizie.Nimic)
    }

    @Test fun `suma cu litere mari este acceptata`() {
        assertEquals(Decizie.Descarca, puls(peServer = pachet(suma = sha.uppercase())))
    }

    @Test fun `pachet deja refuzat - nu se mai descarca, altul da`() {
        assertTrue(puls(respins = sha) is Decizie.Nimic)
        assertEquals(Decizie.Descarca, puls(respins = alt))
    }

    @Test fun `adresa pachetului - doar https si doar serverul tabletei`() {
        assertTrue(puls(peServer = pachet(url = "http://casa.exemplu.ro/aplicatie/gdm-casa.apk")) is Decizie.Nimic)
        assertTrue(puls(peServer = pachet(url = "https://altundeva.ro/gdm-casa.apk")) is Decizie.Nimic)
        assertTrue(puls(peServer = pachet(url = "https://casa.exemplu.ro:8443/gdm-casa.apk")) is Decizie.Nimic)
        assertTrue(puls(peServer = pachet(url = "https://x@casa.exemplu.ro/gdm-casa.apk")) is Decizie.Nimic)
        assertTrue(puls(peServer = pachet(url = "/aplicatie/gdm-casa.apk")) is Decizie.Nimic)
        assertTrue(puls(peServer = pachet(url = "file:///sdcard/x.apk")) is Decizie.Nimic)
        assertTrue(puls(adresa = "http://10.0.2.2:8000", peServer = pachet(url = "http://10.0.2.2:8000/aplicatie/gdm-casa.apk")) is Decizie.Nimic)
        assertEquals(Decizie.Descarca, puls(peServer = pachet(url = "https://CASA.exemplu.ro/aplicatie/gdm-casa.apk")))
    }

    private fun verifica(
        asteptat: String = sha, calculat: String = sha, pachet: String? = "ro.gelateriadamichele.casa",
        versiuneArhiva: Long? = 2, instalata: Long = 1,
    ) = LogicaActualizare.dupaDescarcare(asteptat, calculat, pachet, "ro.gelateriadamichele.casa", versiuneArhiva, instalata)

    @Test fun `fisier corect si mai nou - se instaleaza`() {
        assertEquals(Verificare.Instaleaza, verifica())
        assertEquals(Verificare.Instaleaza, verifica(asteptat = sha.uppercase()))
    }

    @Test fun `suma nu se potriveste - niciodata instalat`() {
        assertTrue(verifica(calculat = alt) is Verificare.Refuza)
        assertTrue(verifica(calculat = "") is Verificare.Refuza)
    }

    @Test fun `versiune egala sau mai veche - niciodata instalat`() {
        assertTrue(verifica(versiuneArhiva = 1, instalata = 1) is Verificare.Refuza)
        assertTrue(verifica(versiuneArhiva = 1, instalata = 5) is Verificare.Refuza)
    }

    @Test fun `fisier care nu este APK sau este alta aplicatie - refuzat`() {
        assertTrue(verifica(pachet = null, versiuneArhiva = null) is Verificare.Refuza)
        assertTrue(verifica(pachet = "com.altceva") is Verificare.Refuza)
    }

    @Test fun `instalarea porneste doar in repaus`() {
        fun poate(ecran: Boolean = true, cosGol: Boolean = true, bon: Boolean = false, ocupat: Boolean = false, repaus: Long = 120) =
            LogicaActualizare.poateInstalaAcum(ecran, cosGol, bon, ocupat, repaus)
        assertTrue(poate())
        assertFalse(poate(ecran = false))
        assertFalse(poate(cosGol = false))
        assertFalse(poate(bon = true))
        assertFalse(poate(ocupat = true))
        assertFalse(poate(repaus = 59))
        assertTrue(poate(repaus = 60))
    }

    @Test fun `hex cu litere mici si zerouri in fata`() {
        assertEquals("000fa0ff", LogicaActualizare.hex(byteArrayOf(0, 0x0f, 0xa0.toByte(), 0xff.toByte())))
    }
}
