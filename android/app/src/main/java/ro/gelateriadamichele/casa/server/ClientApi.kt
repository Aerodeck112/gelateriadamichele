package ro.gelateriadamichele.casa.server

import org.json.JSONObject
import ro.gelateriadamichele.casa.nucleu.Catalog
import java.io.IOException
import java.net.HttpURLConnection
import java.net.URI
import java.net.URL

/** Serverul a răspuns cu o eroare HTTP. */
class ExceptieApi(val status: Int, mesaj: String, val revocat: Boolean) : IOException(mesaj)

/**
 * Clientul HTTP pentru API-ul de dispozitive. Doar HTTPS (cu excepția adreselor locale, în
 * versiunile de test). Tokenul nu este scris niciodată în jurnale sau în mesaje de eroare.
 */
class ClientApi(private val server: String, private val token: () -> String?) {

    fun activeaza(cod: String, nume: String, model: String, versiuneApp: String): Activare =
        Contract.activare(cere("POST", "/api/dispozitiv/activare", Contract.cerereActivare(cod, nume, model, versiuneApp), cuToken = false))

    /** Întoarce JSON-ul brut (pentru cache) și catalogul interpretat. */
    fun catalog(): Pair<String, Catalog> {
        val json = cere("GET", "/api/dispozitiv/catalog", null)
        return json.toString() to Contract.catalog(json)
    }

    fun puls(corp: JSONObject): RaspunsPuls = Contract.raspunsPuls(cere("POST", "/api/dispozitiv/puls", corp))

    /** Trimite un element din coadă și traduce răspunsul în decizia cozii. */
    fun trimite(e: ElementCoada): RezultatTrimitere {
        val cale = when (e.tip) {
            ElementCoada.TIP_VANZARE -> "/api/dispozitiv/vanzari"
            ElementCoada.TIP_RAPORT_Z -> "/api/dispozitiv/rapoarte-z"
            else -> return RezultatTrimitere.Respins("Tip de mesaj necunoscut: ${e.tip}")
        }
        return try {
            cere("POST", cale, JSONObject(e.payload))
            RezultatTrimitere.Acceptat
        } catch (ex: ExceptieApi) {
            when {
                ex.revocat -> RezultatTrimitere.Revocat
                ex.status == 401 -> RezultatTrimitere.Neautorizat
                // 409 = același uuid cu alt conținut: cere verificare manuală. Rămâne în coadă, marcat.
                ex.status == 409 -> RezultatTrimitere.Respins("409 (de verificat manual): ${ex.message}")
                ex.status == 400 || ex.status == 422 -> RezultatTrimitere.Respins("${ex.status}: ${ex.message}")
                else -> RezultatTrimitere.Temporar("${ex.status}: ${ex.message}")
            }
        } catch (ex: IOException) {
            RezultatTrimitere.Temporar(ex.message ?: "Fără legătură la internet")
        } catch (ex: Exception) {
            RezultatTrimitere.Temporar(ex.message ?: ex.javaClass.simpleName)
        }
    }

    private fun cere(metoda: String, cale: String, corp: JSONObject?, cuToken: Boolean = true): JSONObject {
        val conexiune = URL(server.trimEnd('/') + cale).openConnection() as HttpURLConnection
        try {
            conexiune.requestMethod = metoda
            conexiune.connectTimeout = 10_000
            conexiune.readTimeout = 20_000
            conexiune.instanceFollowRedirects = false
            conexiune.setRequestProperty("Accept", "application/json")
            if (cuToken) {
                val t = token() ?: throw ExceptieApi(401, "Dispozitivul nu este activat", false)
                conexiune.setRequestProperty("Authorization", "Bearer $t")
            }
            if (corp != null) {
                conexiune.doOutput = true
                conexiune.setRequestProperty("Content-Type", "application/json; charset=utf-8")
                conexiune.outputStream.use { it.write(corp.toString().toByteArray(Charsets.UTF_8)) }
            }
            val status = conexiune.responseCode
            val text = (if (status in 200..299) conexiune.inputStream else conexiune.errorStream)
                ?.use { it.readBytes().toString(Charsets.UTF_8) }.orEmpty()
            val json = try { JSONObject(text.ifBlank { "{}" }) } catch (_: Exception) { JSONObject() }
            if (status !in 200..299) {
                var mesaj = json.optString("mesaj").ifBlank { json.optString("message") }
                    .ifBlank { "Serverul a răspuns cu eroarea $status" }
                // La 422 serverul trimite și {erori: {camp: [mesaje]}} — le păstrăm pentru diagnostic.
                json.optJSONObject("erori")?.let { mesaj += " " + it.toString().take(300) }
                throw ExceptieApi(status, mesaj, revocat = status == 401 && json.optBoolean("revocat", false))
            }
            return json
        } finally {
            conexiune.disconnect()
        }
    }

    companion object {
        /**
         * Verifică și normalizează adresa serverului. Acceptă doar https://; http:// este permis
         * numai pentru emulator/localhost și numai când [permiteHttpLocal] este true (build de test).
         * @throws IllegalArgumentException cu mesaj în română
         */
        fun normalizeazaServer(adresa: String, permiteHttpLocal: Boolean): String {
            var a = adresa.trim().trimEnd('/')
            if (a.isEmpty()) throw IllegalArgumentException("Introduceți adresa serverului.")
            if (!a.contains("://")) a = "https://$a"
            val uri = try { URI(a) } catch (_: Exception) { throw IllegalArgumentException("Adresa serverului nu este validă.") }
            val gazda = uri.host ?: throw IllegalArgumentException("Adresa serverului nu este validă.")
            when (uri.scheme?.lowercase()) {
                "https" -> {}
                "http" -> if (!(permiteHttpLocal && gazda in setOf("10.0.2.2", "localhost", "127.0.0.1"))) {
                    throw IllegalArgumentException("Adresa serverului trebuie să înceapă cu https://")
                }
                else -> throw IllegalArgumentException("Adresa serverului trebuie să înceapă cu https://")
            }
            if (uri.userInfo != null || uri.query != null || uri.fragment != null) {
                throw IllegalArgumentException("Adresa serverului nu este validă.")
            }
            return a
        }
    }
}
