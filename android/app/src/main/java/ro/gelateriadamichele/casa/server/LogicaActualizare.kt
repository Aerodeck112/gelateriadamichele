package ro.gelateriadamichele.casa.server

import java.net.URI

/**
 * Deciziile actualizării automate, fără nicio legătură cu Android (ca să poată fi testate).
 *
 * Reguli:
 *  - se instalează singură doar dacă aplicația este proprietarul dispozitivului (mod chioșc);
 *  - fișierul se descarcă numai prin HTTPS, de pe același server cu care lucrează tableta;
 *  - nu se instalează niciodată un fișier a cărui sumă SHA-256 nu este cea anunțată de server;
 *  - nu se instalează niciodată o versiune mai veche sau egală (se compară versionCode din APK);
 *  - instalarea pornește doar când nu este niciun bon în lucru și coșul este gol.
 */
object LogicaActualizare {

    sealed class Decizie {
        data class Nimic(val motiv: String) : Decizie()
        /** Există altă versiune pe server, dar aplicația nu poate instala singură: doar anunță. */
        object Anunta : Decizie()
        object Descarca : Decizie()
    }

    sealed class Verificare {
        object Instaleaza : Verificare()
        data class Refuza(val motiv: String) : Verificare()
    }

    /**
     * Ce facem când semnalul de viață aduce descrierea pachetului de pe server.
     * @param shaInstalat suma SHA-256 a APK-ului instalat acum (dacă a putut fi calculată)
     * @param shaRespins suma unui pachet deja descărcat și refuzat (ca să nu-l descărcăm la nesfârșit)
     */
    fun laPuls(
        versiuneInstalata: String,
        shaInstalat: String?,
        peServer: AplicatieServer?,
        adresaServer: String,
        esteProprietar: Boolean,
        shaRespins: String?,
    ): Decizie {
        if (peServer == null) return Decizie.Nimic("niciun pachet pe server")
        val sha = peServer.sha256.trim().lowercase()
        if (!Regex("[0-9a-f]{64}").matches(sha)) return Decizie.Nimic("serverul nu a trimis o sumă SHA-256 validă")
        if (shaInstalat != null && sha == shaInstalat.lowercase()) return Decizie.Nimic("pachetul de pe server este cel instalat")
        if (peServer.versiune.trim() == versiuneInstalata.trim()) return Decizie.Nimic("aceeași versiune")
        if (!esteProprietar) return Decizie.Anunta
        if (shaRespins != null && sha == shaRespins.lowercase()) return Decizie.Nimic("pachetul a fost deja verificat și refuzat")
        if (!adresaPermisa(peServer.url, adresaServer)) return Decizie.Nimic("adresa pachetului nu este pe serverul tabletei (HTTPS)")
        return Decizie.Descarca
    }

    /** Doar https:// și doar aceeași gazdă (și port) ca serverul la care este activată tableta. */
    fun adresaPermisa(url: String, adresaServer: String): Boolean = try {
        val u = URI(url.trim())
        val s = URI(adresaServer.trim())
        u.scheme.equals("https", ignoreCase = true) && s.scheme.equals("https", ignoreCase = true) &&
            u.host != null && u.host.equals(s.host, ignoreCase = true) && u.port == s.port && u.userInfo == null
    } catch (_: Exception) {
        false
    }

    /** După descărcare: se instalează doar pachetul nostru, cu suma corectă și cu versiune mai mare. */
    fun dupaDescarcare(
        shaAsteptat: String,
        shaCalculat: String,
        pachetArhiva: String?,
        pachetNostru: String,
        versiuneArhiva: Long?,
        versiuneInstalata: Long,
    ): Verificare = when {
        !shaAsteptat.trim().equals(shaCalculat.trim(), ignoreCase = true) ->
            Verificare.Refuza("suma SHA-256 a fișierului descărcat nu este cea anunțată de server")
        pachetArhiva == null || versiuneArhiva == null -> Verificare.Refuza("fișierul descărcat nu este un APK valid")
        pachetArhiva != pachetNostru -> Verificare.Refuza("fișierul descărcat este altă aplicație ($pachetArhiva)")
        versiuneArhiva <= versiuneInstalata ->
            Verificare.Refuza("versiunea de pe server ($versiuneArhiva) nu este mai nouă decât cea instalată ($versiuneInstalata)")
        else -> Verificare.Instaleaza
    }

    /** Instalarea repornește aplicația: doar pe ecranul de vânzare, în repaus, fără nimic în lucru. */
    fun poateInstalaAcum(
        peEcranulDeVanzare: Boolean,
        cosGol: Boolean,
        bonInLucru: Boolean,
        operatiuneInCurs: Boolean,
        secundeDeLaUltimaAtingere: Long,
    ): Boolean = peEcranulDeVanzare && cosGol && !bonInLucru && !operatiuneInCurs && secundeDeLaUltimaAtingere >= REPAUS_SECUNDE

    /** Cât timp trebuie să nu fi atins nimeni ecranul înainte de instalare. */
    const val REPAUS_SECUNDE = 60L

    fun hex(octeti: ByteArray): String = octeti.joinToString("") { (it.toInt() and 0xFF).toString(16).padStart(2, '0') }
}
