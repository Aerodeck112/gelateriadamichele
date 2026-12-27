package ro.gelateriadamichele.casa

import android.annotation.SuppressLint
import android.app.PendingIntent
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.pm.PackageInstaller
import android.content.pm.PackageManager
import android.os.Build
import ro.gelateriadamichele.casa.server.AplicatieServer
import ro.gelateriadamichele.casa.server.LogicaActualizare
import java.io.File
import java.net.HttpURLConnection
import java.net.URL
import java.security.MessageDigest

/**
 * Actualizarea automată a aplicației (doar în modul chioșc, ca proprietar al dispozitivului):
 * descarcă pachetul anunțat de server, îi verifică suma SHA-256 și versiunea, apoi îl instalează
 * fără întrebări când casa este în repaus. Regulile sunt în [LogicaActualizare].
 */
@SuppressLint("StaticFieldLeak")
object Actualizare {
    enum class Stare { NIMIC, DISPONIBILA, SE_DESCARCA, PREGATITA, SE_INSTALEAZA, ESUATA }

    private const val MARIME_MAXIMA = 150L * 1024 * 1024
    const val ACTIUNE_REZULTAT = "ro.gelateriadamichele.casa.ACTUALIZARE_REZULTAT"

    @Volatile var stare: Stare = Stare.NIMIC
        private set
    @Volatile var mesaj: String = ""
        private set
    @Volatile var versiuneNoua: String = ""
        private set

    private fun fisier(c: Context) = File(c.filesDir, "actualizare.apk")

    private fun versiuneInstalata(c: Context): Long {
        val info = c.packageManager.getPackageInfo(c.packageName, 0)
        return info.longVersionCode
    }

    /** Suma SHA-256 a APK-ului instalat, calculată o dată pe versiune. */
    private fun shaInstalat(c: Context): String? = try {
        val setari = App.setari(c)
        val cheie = versiuneInstalata(c).toString() + ":" + File(c.packageCodePath).lastModified()
        if (setari.shaInstalatCheie != cheie) {
            setari.shaInstalat = sha256(File(c.packageCodePath))
            setari.shaInstalatCheie = cheie
        }
        setari.shaInstalat
    } catch (_: Exception) {
        null
    }

    private fun sha256(f: File): String {
        val md = MessageDigest.getInstance("SHA-256")
        f.inputStream().use { intrare ->
            val tampon = ByteArray(64 * 1024)
            while (true) {
                val n = intrare.read(tampon)
                if (n < 0) break
                md.update(tampon, 0, n)
            }
        }
        return LogicaActualizare.hex(md.digest())
    }

    /** Chemată pe firul de sincronizare, după fiecare semnal de viață. */
    fun laPuls(c: Context, peServer: AplicatieServer?) {
        if (stare == Stare.SE_INSTALEAZA || stare == Stare.SE_DESCARCA) return
        val setari = App.setari(c)
        val decizie = LogicaActualizare.laPuls(
            BuildConfig.VERSION_NAME, shaInstalat(c), peServer, setari.server, Chiosc.esteProprietar(c), setari.shaActualizareRespinsa.ifBlank { null },
        )
        when (decizie) {
            is LogicaActualizare.Decizie.Nimic -> {
                // Serverul nu mai cere această actualizare: pachetul în așteptare se aruncă.
                fisier(c).delete()
                if (stare != Stare.ESUATA) seteaza(Stare.NIMIC, decizie.motiv)
            }
            LogicaActualizare.Decizie.Anunta -> {
                versiuneNoua = peServer!!.versiune
                seteaza(Stare.DISPONIBILA, "Versiune nouă disponibilă: ${peServer.versiune}")
            }
            LogicaActualizare.Decizie.Descarca -> {
                versiuneNoua = peServer!!.versiune
                if (stare == Stare.PREGATITA && setari.shaActualizarePregatita.equals(peServer.sha256, ignoreCase = true) && fisier(c).exists()) return
                descarca(c, peServer)
            }
        }
    }

    private fun descarca(c: Context, peServer: AplicatieServer) {
        val setari = App.setari(c)
        val tinta = fisier(c)
        seteaza(Stare.SE_DESCARCA, "Se descarcă versiunea ${peServer.versiune}…")
        try {
            val conexiune = URL(peServer.url).openConnection() as HttpURLConnection
            conexiune.connectTimeout = 15_000
            conexiune.readTimeout = 30_000
            conexiune.instanceFollowRedirects = false
            val md = MessageDigest.getInstance("SHA-256")
            try {
                if (conexiune.responseCode != 200) throw java.io.IOException("serverul a răspuns ${conexiune.responseCode}")
                var total = 0L
                conexiune.inputStream.use { intrare ->
                    tinta.outputStream().use { iesire ->
                        val tampon = ByteArray(64 * 1024)
                        while (true) {
                            val n = intrare.read(tampon)
                            if (n < 0) break
                            total += n
                            if (total > MARIME_MAXIMA) throw java.io.IOException("fișier prea mare")
                            md.update(tampon, 0, n)
                            iesire.write(tampon, 0, n)
                        }
                    }
                }
            } finally {
                conexiune.disconnect()
            }
            val arhiva = c.packageManager.getPackageArchiveInfo(tinta.absolutePath, 0)
            val versiuneArhiva = arhiva?.let { it.longVersionCode }
            val verificare = LogicaActualizare.dupaDescarcare(
                peServer.sha256, LogicaActualizare.hex(md.digest()), arhiva?.packageName, c.packageName, versiuneArhiva, versiuneInstalata(c),
            )
            when (verificare) {
                LogicaActualizare.Verificare.Instaleaza -> {
                    setari.shaActualizarePregatita = peServer.sha256.lowercase()
                    seteaza(Stare.PREGATITA, "Versiunea ${peServer.versiune} este descărcată și verificată; se instalează când casa este în repaus.")
                }
                is LogicaActualizare.Verificare.Refuza -> {
                    tinta.delete()
                    setari.shaActualizareRespinsa = peServer.sha256.lowercase()
                    seteaza(Stare.ESUATA, "Actualizare refuzată: ${verificare.motiv}.")
                }
            }
        } catch (e: Exception) {
            // Eroare de rețea: nu marcăm pachetul ca refuzat; se reîncearcă la următorul semnal de viață.
            tinta.delete()
            seteaza(Stare.NIMIC, "Descărcarea actualizării nu a reușit: ${e.message ?: e.javaClass.simpleName}")
        }
    }

    /**
     * Pornește instalarea dacă un pachet verificat așteaptă. Se cheamă de pe ecranul de vânzare,
     * numai când [LogicaActualizare.poateInstalaAcum] este adevărat. Întoarce true dacă a pornit.
     */
    fun instaleazaDacaEstePregatita(c: Context): Boolean {
        if (stare != Stare.PREGATITA || !Chiosc.esteProprietar(c)) return false
        val f = fisier(c)
        val setari = App.setari(c)
        try {
            // Verificăm din nou fișierul de pe disc chiar înainte de instalare.
            if (!f.exists() || !sha256(f).equals(setari.shaActualizarePregatita, ignoreCase = true)) {
                f.delete(); seteaza(Stare.NIMIC, "Pachetul descărcat nu mai este valid; se descarcă din nou."); return false
            }
            seteaza(Stare.SE_INSTALEAZA, "Se actualizează aplicația…")
            val instalator = c.packageManager.packageInstaller
            val parametri = PackageInstaller.SessionParams(PackageInstaller.SessionParams.MODE_FULL_INSTALL).apply {
                setAppPackageName(c.packageName)
                setSize(f.length())
                if (Build.VERSION.SDK_INT >= 31) setRequireUserAction(PackageInstaller.SessionParams.USER_ACTION_NOT_REQUIRED)
            }
            val id = instalator.createSession(parametri)
            instalator.openSession(id).use { sesiune ->
                sesiune.openWrite("gdm-casa.apk", 0, f.length()).use { iesire ->
                    f.inputStream().use { it.copyTo(iesire, 64 * 1024) }
                    sesiune.fsync(iesire)
                }
                val intentie = Intent(c, ActualizareReceiver::class.java).setAction(ACTIUNE_REZULTAT)
                val steaguri = PendingIntent.FLAG_UPDATE_CURRENT or (if (Build.VERSION.SDK_INT >= 31) PendingIntent.FLAG_MUTABLE else 0)
                sesiune.commit(PendingIntent.getBroadcast(c, id, intentie, steaguri).intentSender)
            }
            return true
        } catch (e: Exception) {
            esuat(c, e.message ?: e.javaClass.simpleName)
            return false
        }
    }

    /** Instalarea nu a reușit: nu mai încercăm același pachet (până apare altul pe server). */
    fun esuat(c: Context, motiv: String) {
        val setari = App.setari(c)
        setari.shaActualizareRespinsa = setari.shaActualizarePregatita
        fisier(c).delete()
        seteaza(Stare.ESUATA, "Actualizarea nu a reușit: $motiv")
    }

    /** După repornirea într-o versiune nouă: curățenie. */
    fun dupaActualizare(c: Context) {
        fisier(c).delete()
        val setari = App.setari(c)
        setari.shaActualizarePregatita = ""
        setari.shaActualizareRespinsa = ""
    }

    private fun seteaza(nou: Stare, text: String) {
        stare = nou; mesaj = text
        Sincronizare.anuntaAscultatorii()
    }
}

/** Primește rezultatul instalării de la sistem. La reușită, procesul este oricum repornit. */
class ActualizareReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action != Actualizare.ACTIUNE_REZULTAT) return
        when (val status = intent.getIntExtra(PackageInstaller.EXTRA_STATUS, PackageInstaller.STATUS_FAILURE)) {
            PackageInstaller.STATUS_SUCCESS -> {}
            PackageInstaller.STATUS_PENDING_USER_ACTION -> {
                // Nu ar trebui să apară pentru proprietarul dispozitivului; nu deschidem dialoguri în chioșc.
                try {
                    context.packageManager.packageInstaller.abandonSession(intent.getIntExtra(PackageInstaller.EXTRA_SESSION_ID, -1))
                } catch (_: Exception) {
                }
                Actualizare.esuat(context, "sistemul cere confirmarea utilizatorului (aplicația nu este proprietarul dispozitivului?)")
            }
            else -> Actualizare.esuat(
                context,
                (intent.getStringExtra(PackageInstaller.EXTRA_STATUS_MESSAGE) ?: "eroare") + " (cod $status)",
            )
        }
    }
}
