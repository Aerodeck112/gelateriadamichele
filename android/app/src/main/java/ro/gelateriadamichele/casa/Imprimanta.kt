package ro.gelateriadamichele.casa

import android.Manifest
import android.annotation.SuppressLint
import android.bluetooth.BluetoothDevice
import android.bluetooth.BluetoothManager
import android.bluetooth.BluetoothSocket
import android.content.Context
import android.content.pm.PackageManager
import android.os.Build
import android.os.Handler
import android.os.Looper
import ro.gelateriadamichele.casa.datecs.CasaDeMarcat
import ro.gelateriadamichele.casa.datecs.DialectX
import ro.gelateriadamichele.casa.datecs.ExceptieLegatura
import ro.gelateriadamichele.casa.datecs.JurnalCadre
import ro.gelateriadamichele.casa.datecs.LegaturaDatecs
import ro.gelateriadamichele.casa.datecs.StareImprimanta
import java.io.IOException
import java.util.UUID
import java.util.concurrent.CopyOnWriteArrayList
import java.util.concurrent.Executors

/** Nu se poate ajunge la casa de marcat (neconfigurată, Bluetooth oprit, aparat stins…). */
class ExceptieConectare(mesaj: String, cauza: Throwable? = null) : IOException(mesaj, cauza)

/**
 * Legătura Bluetooth (SPP) cu casa de marcat. Toate operațiunile rulează pe un singur fir de
 * execuție, una după alta, pentru că aparatul acceptă o singură comandă odată.
 */
@SuppressLint("StaticFieldLeak")
object Imprimanta {
    private val SPP: UUID = UUID.fromString("00001101-0000-1000-8000-00805F9B34FB")

    enum class Stare { NECONFIGURATA, DECONECTATA, CONECTATA, EROARE }

    private lateinit var context: Context
    private val fir = Executors.newSingleThreadExecutor { r -> Thread(r, "casa-de-marcat").apply { isDaemon = true } }
    private val principal = Handler(Looper.getMainLooper())
    private val ascultatori = CopyOnWriteArrayList<() -> Unit>()

    val jurnal = JurnalCadre(300)

    private var soclu: BluetoothSocket? = null
    private var legatura: LegaturaDatecs? = null
    private var casa: CasaDeMarcat? = null

    @Volatile var stare: Stare = Stare.DECONECTATA
        private set
    @Volatile var mesaj: String = ""
        private set
    @Volatile var ultimaStare: StareImprimanta? = null
        private set

    val esteConectata: Boolean get() = stare == Stare.CONECTATA

    fun initializeaza(c: Context) {
        context = c.applicationContext
        if (App.setari(context).imprimantaMac.isEmpty()) seteaza(Stare.NECONFIGURATA, "Casa de marcat nu este aleasă")
    }

    fun asculta(f: () -> Unit) { ascultatori.add(f) }
    fun nuMaiAsculta(f: () -> Unit) { ascultatori.remove(f) }

    private fun seteaza(nou: Stare, text: String) {
        stare = nou; mesaj = text
        principal.post { ascultatori.forEach { it() } }
    }

    fun arePermisiune(c: Context): Boolean =
        Build.VERSION.SDK_INT < Build.VERSION_CODES.S ||
            c.checkSelfPermission(Manifest.permission.BLUETOOTH_CONNECT) == PackageManager.PERMISSION_GRANTED

    /** Aparatele Bluetooth deja asociate în setările Android. */
    @SuppressLint("MissingPermission")
    fun asociate(c: Context): List<Pair<String, String>> {
        if (!arePermisiune(c)) return emptyList()
        val adaptor = (c.getSystemService(Context.BLUETOOTH_SERVICE) as BluetoothManager).adapter ?: return emptyList()
        return try {
            adaptor.bondedDevices.orEmpty().map { (it.name ?: "Fără nume") to it.address }.sortedBy { it.first }
        } catch (_: SecurityException) {
            emptyList()
        }
    }

    /**
     * Rulează [operatie] pe firul casei de marcat și întoarce rezultatul pe firul interfeței.
     * [operatie] primește o funcție care dă legătura curentă (și reconectează dacă s-a rupt).
     */
    fun <T> ruleaza(operatie: (casa: () -> CasaDeMarcat) -> T, gata: (Result<T>) -> Unit) {
        fir.execute {
            val rezultat = try {
                Result.success(operatie { asigura() })
            } catch (e: Throwable) {
                if (e is ExceptieLegatura) inchide("Legătura s-a întrerupt")
                Result.failure(e)
            }
            casa?.ultimaStare?.let { ultimaStare = it }
            if (stare == Stare.CONECTATA) {
                // Reîmprospătează mesajul de stare (hârtie, bon deschis etc.).
                seteaza(Stare.CONECTATA, ultimaStare?.rezumat ?: "Conectată")
            }
            principal.post { gata(rezultat) }
        }
    }

    /** Verifică legătura (comanda de stare) fără să deranjeze interfața. */
    fun verifica() = ruleaza({ casa -> casa().stare() }) {}

    fun deconecteaza() = fir.execute { inchide("Deconectată") }

    private fun inchide(text: String) {
        legatura?.inchide()
        try { soclu?.close() } catch (_: IOException) {}
        legatura = null; soclu = null; casa = null
        val mac = App.setari(context).imprimantaMac
        if (mac.isEmpty()) seteaza(Stare.NECONFIGURATA, "Casa de marcat nu este aleasă") else seteaza(Stare.DECONECTATA, text)
    }

    @SuppressLint("MissingPermission")
    private fun asigura(): CasaDeMarcat {
        val setari = App.setari(context)
        val existenta = casa
        val cfg = setari.configOperator
        if (existenta != null && legatura?.esteInchisa == false && soclu?.isConnected == true) {
            // Setările operatorului se pot schimba între operațiuni.
            if (existenta.config == cfg) return existenta
            return CasaDeMarcat(legatura!!, DialectX(), cfg).also { casa = it }
        }
        inchide("Se conectează…")
        val mac = setari.imprimantaMac
        if (mac.isEmpty()) throw ExceptieConectare("Casa de marcat nu este aleasă. Alegeți-o în Setări.")
        if (!arePermisiune(context)) throw ExceptieConectare("Aplicația nu are permisiunea Bluetooth.")
        val adaptor = (context.getSystemService(Context.BLUETOOTH_SERVICE) as BluetoothManager).adapter
            ?: throw ExceptieConectare("Tableta nu are Bluetooth.")
        if (!adaptor.isEnabled) {
            seteaza(Stare.EROARE, "Bluetooth oprit")
            throw ExceptieConectare("Bluetooth este oprit pe tabletă. Porniți-l și încercați din nou.")
        }
        try {
            val aparat: BluetoothDevice = adaptor.getRemoteDevice(mac)
            adaptor.cancelDiscovery()
            val s = aparat.createRfcommSocketToServiceRecord(SPP)
            s.connect()
            soclu = s
            val l = LegaturaDatecs(s.inputStream, s.outputStream, timeoutMs = setari.timeoutMs, incercari = 4, jurnal = jurnal)
            legatura = l
            val c = CasaDeMarcat(l, DialectX(), cfg)
            casa = c
            seteaza(Stare.CONECTATA, "Conectată")
            return c
        } catch (e: IOException) {
            try { soclu?.close() } catch (_: IOException) {}
            soclu = null
            seteaza(Stare.EROARE, "Nu răspunde")
            throw ExceptieConectare(
                "Nu s-a putut face legătura cu casa de marcat. Verificați că este pornită, aproape de tabletă " +
                    "și în modul de lucru cu calculatorul.", e,
            )
        } catch (e: SecurityException) {
            seteaza(Stare.EROARE, "Fără permisiune Bluetooth")
            throw ExceptieConectare("Aplicația nu are permisiunea Bluetooth.", e)
        } catch (e: IllegalArgumentException) {
            throw ExceptieConectare("Adresa casei de marcat nu este validă. Alegeți din nou aparatul în Setări.", e)
        }
    }
}
