package ro.gelateriadamichele.casa

import android.content.Context
import android.content.SharedPreferences
import android.util.Base64
import org.json.JSONObject
import ro.gelateriadamichele.casa.datecs.ConfigOperator
import ro.gelateriadamichele.casa.nucleu.Catalog
import ro.gelateriadamichele.casa.server.Contract
import java.io.File
import java.security.MessageDigest
import java.security.SecureRandom
import javax.crypto.SecretKeyFactory
import javax.crypto.spec.PBEKeySpec

/** Setările aplicației, ținute în stocarea privată a aplicației. */
class Setari(private val context: Context) {
    private val p: SharedPreferences = context.getSharedPreferences("setari", Context.MODE_PRIVATE)

    private fun text(cheie: String): String = p.getString(cheie, "") ?: ""
    private fun scrie(cheie: String, valoare: String?) = p.edit().putString(cheie, valoare).apply()

    // --- server și activare ---
    var server: String
        get() = text("server")
        set(v) = scrie("server", v)

    /** Tokenul dispozitivului, criptat pe disc. Nu se scrie niciodată în jurnale. */
    var token: String?
        get() = Seif.decripteaza(p.getString("token", null))
        set(v) = scrie("token", v?.let { Seif.cripteaza(it) })

    val esteActivat: Boolean get() = !p.getString("token", null).isNullOrEmpty()

    var dispozitivNume: String
        get() = text("dispozitiv_nume")
        set(v) = scrie("dispozitiv_nume", v)
    var casaNume: String
        get() = text("casa_nume")
        set(v) = scrie("casa_nume", v)
    var locatieNume: String
        get() = text("locatie_nume")
        set(v) = scrie("locatie_nume", v)

    /** Codul de activare primit prin QR, până când activarea reușește. */
    var codProvizionare: String
        get() = text("cod_provizionare")
        set(v) = scrie("cod_provizionare", v)

    var revocat: Boolean
        get() = p.getBoolean("revocat", false)
        set(v) = p.edit().putBoolean("revocat", v).apply()

    /** Serverul nu mai recunoaște tokenul (401 fără „revocat”): trebuie un cod nou de activare. */
    var reactivareNecesara: Boolean
        get() = p.getBoolean("reactivare", false)
        set(v) = p.edit().putBoolean("reactivare", v).apply()

    var aplicatiePeServer: String
        get() = text("aplicatie_server")
        set(v) = scrie("aplicatie_server", v)

    // --- actualizarea automată ---
    var shaInstalat: String
        get() = text("sha_instalat")
        set(v) = scrie("sha_instalat", v)
    var shaInstalatCheie: String
        get() = text("sha_instalat_cheie")
        set(v) = scrie("sha_instalat_cheie", v)
    var shaActualizarePregatita: String
        get() = text("sha_actualizare_pregatita")
        set(v) = scrie("sha_actualizare_pregatita", v)
    var shaActualizareRespinsa: String
        get() = text("sha_actualizare_respinsa")
        set(v) = scrie("sha_actualizare_respinsa", v)

    // --- casa de marcat ---
    var imprimantaMac: String
        get() = text("imprimanta_mac")
        set(v) = scrie("imprimanta_mac", v)
    var imprimantaNume: String
        get() = text("imprimanta_nume")
        set(v) = scrie("imprimanta_nume", v)

    /** Cât așteptăm un răspuns înainte de retransmitere (manualul cere 500 ms; Bluetooth are întârzieri). */
    var timeoutMs: Long
        get() = p.getLong("timeout_ms", 1000)
        set(v) = p.edit().putLong("timeout_ms", v.coerceIn(300, 5000)).apply()

    var configOperator: ConfigOperator
        get() = ConfigOperator(
            codOperator = p.getString("op_cod", "1") ?: "1",
            parolaOperator = Seif.decripteaza(p.getString("op_parola", null)) ?: "",
            numarCasa = p.getString("op_casa", "1") ?: "1",
            grupeTva = perechi(p.getString("grupe_tva", null)) ?: ConfigOperator.GRUPE_TVA_IMPLICITE,
            coduriPlata = perechi(p.getString("coduri_plata", null)) ?: ConfigOperator.CODURI_PLATA_IMPLICITE,
        )
        set(v) {
            p.edit()
                .putString("op_cod", v.codOperator)
                .putString("op_parola", if (v.parolaOperator.isEmpty()) null else Seif.cripteaza(v.parolaOperator))
                .putString("op_casa", v.numarCasa)
                .putString("grupe_tva", inText(v.grupeTva))
                .putString("coduri_plata", inText(v.coduriPlata))
                .apply()
        }

    // --- Raport Z ---
    var ultimulZLa: Long
        get() = p.getLong("ultimul_z_la", 0)
        set(v) = p.edit().putLong("ultimul_z_la", v).apply()

    // --- codul de service (protejează ecranul de Setări) ---
    val areCodService: Boolean get() = text("service_hash").isNotEmpty()

    fun seteazaCodService(cod: String) {
        val sare = ByteArray(16).also { SecureRandom().nextBytes(it) }
        p.edit()
            .putString("service_sare", Base64.encodeToString(sare, Base64.NO_WRAP))
            .putString("service_hash", hash(cod, sare))
            .apply()
    }

    fun verificaCodService(cod: String): Boolean {
        val sare = try { Base64.decode(text("service_sare"), Base64.NO_WRAP) } catch (_: Exception) { return false }
        return MessageDigest.isEqual(hash(cod, sare).toByteArray(), text("service_hash").toByteArray())
    }

    private fun hash(cod: String, sare: ByteArray): String {
        val spec = PBEKeySpec(cod.toCharArray(), sare, 120_000, 256)
        val octeti = SecretKeyFactory.getInstance("PBKDF2WithHmacSHA256").generateSecret(spec).encoded
        return Base64.encodeToString(octeti, Base64.NO_WRAP)
    }

    // --- catalogul, păstrat pe disc pentru lucrul fără internet ---
    private val fisierCatalog get() = File(context.filesDir, "catalog.json")

    fun salveazaCatalog(json: String) {
        val temporar = File(context.filesDir, "catalog.json.tmp")
        temporar.writeText(json)
        temporar.renameTo(fisierCatalog)
    }

    fun citesteCatalog(): Catalog? = try {
        if (fisierCatalog.exists()) Contract.catalog(JSONObject(fisierCatalog.readText())) else null
    } catch (_: Exception) {
        null
    }

    /** Șterge legătura cu serverul (la revocare sau reactivare). Vânzările netrimise rămân în coadă. */
    fun stergeActivarea() {
        p.edit().remove("token").remove("cod_provizionare").putBoolean("reactivare", false).apply()
    }

    companion object {
        /** "A=1 B=2" → {A:1, B:2}; null dacă textul e gol sau greșit. */
        fun perechi(text: String?): Map<String, String>? {
            if (text.isNullOrBlank()) return null
            val rezultat = LinkedHashMap<String, String>()
            for (parte in text.trim().split(Regex("[\\s,;]+"))) {
                val kv = parte.split('=')
                if (kv.size != 2 || kv[0].isBlank() || kv[1].isBlank()) return null
                rezultat[kv[0].trim().let { if (it.length == 1) it.uppercase() else it.lowercase() }] = kv[1].trim()
            }
            return rezultat.ifEmpty { null }
        }

        fun inText(m: Map<String, String>): String = m.entries.joinToString(" ") { it.key + "=" + it.value }
    }
}
