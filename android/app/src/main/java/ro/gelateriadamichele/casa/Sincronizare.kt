package ro.gelateriadamichele.casa

import android.annotation.SuppressLint
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.os.BatteryManager
import android.os.Handler
import android.os.Looper
import ro.gelateriadamichele.casa.server.ClientApi
import ro.gelateriadamichele.casa.server.CoadaTrimitere
import ro.gelateriadamichele.casa.server.Contract
import ro.gelateriadamichele.casa.server.ExceptieApi
import java.util.concurrent.CopyOnWriteArrayList
import java.util.concurrent.Executors
import java.util.concurrent.TimeUnit

/**
 * Legătura cu serverul, în fundal: trimite coada de vânzări (cu reîncercări), semnalul de viață
 * și aduce catalogul când se schimbă. Aplicația fiind mereu pe ecran (chioșc), lucrul se face
 * într-un fir al procesului, fără servicii de sistem.
 */
@SuppressLint("StaticFieldLeak")
object Sincronizare {
    private lateinit var context: Context
    private val fir = Executors.newSingleThreadScheduledExecutor { r -> Thread(r, "sincronizare").apply { isDaemon = true } }
    private val principal = Handler(Looper.getMainLooper())
    private val ascultatori = CopyOnWriteArrayList<() -> Unit>()
    private var ultimulPuls = 0L
    private var actualizarePeServer: ro.gelateriadamichele.casa.server.AplicatieServer? = null
    private var pulsPrimit = false

    @Volatile var ultimaEroare: String? = null
        private set
    @Volatile var ultimaReusita: Long = 0
        private set

    fun asculta(f: () -> Unit) { ascultatori.add(f) }
    fun nuMaiAsculta(f: () -> Unit) { ascultatori.remove(f) }
    private fun anunta() = principal.post { ascultatori.forEach { it() } }
    fun anuntaAscultatorii() { anunta() }

    fun porneste(c: Context) {
        context = c.applicationContext
        fir.scheduleWithFixedDelay({ pas(false) }, 3, 20, TimeUnit.SECONDS)
    }

    /** Cere o sincronizare imediată (după un bon emis sau din Setări). */
    fun acum(fortat: Boolean = false, gata: (() -> Unit)? = null) {
        fir.execute {
            pas(fortat)
            if (gata != null) principal.post(gata)
        }
    }

    fun client(): ClientApi {
        val setari = App.setari(context)
        return ClientApi(setari.server) { setari.token }
    }

    private fun pas(fortat: Boolean) {
        try {
            val setari = App.setari(context)
            if (!setari.esteActivat || setari.revocat) return
            val api = client()
            val baza = App.bazaDate(context)

            val rezumat = CoadaTrimitere(baza, api::trimite).proceseaza()
            if (rezumat.revocat) return revocat()
            if (rezumat.neautorizat) { setari.reactivareNecesara = true; anunta(); return }
            if (rezumat.trimise > 0) ultimaReusita = System.currentTimeMillis()
            ultimaEroare = rezumat.ultimaEroare

            val acum = System.currentTimeMillis()
            val faraCatalog = setari.citesteCatalog() == null
            if (fortat || faraCatalog || acum - ultimulPuls >= 3 * 60_000) {
                ultimulPuls = acum
                val puls = api.puls(
                    Contract.puls(BuildConfig.VERSION_NAME, Imprimanta.esteConectata, Imprimanta.mesaj.take(200), baterie()),
                )
                ultimaReusita = System.currentTimeMillis()
                if (rezumat.ultimaEroare == null) ultimaEroare = null
                setari.reactivareNecesara = false
                setari.aplicatiePeServer = puls.aplicatie?.versiune.orEmpty()
                if (puls.revocat) return revocat()
                actualizarePeServer = puls.aplicatie
                pulsPrimit = true
                val local = setari.citesteCatalog()
                if (local == null || fortat || (puls.catalogVersiune != null && puls.catalogVersiune != local.versiune)) {
                    val (json, catalog) = api.catalog()
                    setari.salveazaCatalog(json)
                    if (catalog.casa.isNotBlank()) setari.casaNume = catalog.casa
                    if (catalog.locatie.isNotBlank()) setari.locatieNume = catalog.locatie
                }
            }
            // Actualizarea se verifică după catalog, ca o descărcare lungă să nu întârzie vânzarea.
            if (pulsPrimit) { pulsPrimit = false; Actualizare.laPuls(context, actualizarePeServer) }
        } catch (e: ExceptieApi) {
            if (e.revocat) return revocat()
            if (e.status == 401) App.setari(context).reactivareNecesara = true
            ultimaEroare = e.message
        } catch (e: Exception) {
            ultimaEroare = e.message ?: "Fără legătură la internet"
        } finally {
            anunta()
        }
    }

    private fun revocat() {
        val setari = App.setari(context)
        setari.revocat = true
        setari.token = null
        anunta()
    }

    private fun baterie(): Int? {
        val i = context.registerReceiver(null, IntentFilter(Intent.ACTION_BATTERY_CHANGED)) ?: return null
        val nivel = i.getIntExtra(BatteryManager.EXTRA_LEVEL, -1)
        val scala = i.getIntExtra(BatteryManager.EXTRA_SCALE, -1)
        return if (nivel >= 0 && scala > 0) nivel * 100 / scala else null
    }
}
