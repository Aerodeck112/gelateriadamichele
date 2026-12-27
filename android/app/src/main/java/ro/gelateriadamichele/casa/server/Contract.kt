package ro.gelateriadamichele.casa.server

import org.json.JSONArray
import org.json.JSONObject
import ro.gelateriadamichele.casa.datecs.BonInCurs
import ro.gelateriadamichele.casa.datecs.RezultatRaport
import ro.gelateriadamichele.casa.datecs.StadiuBon
import ro.gelateriadamichele.casa.nucleu.Bani
import ro.gelateriadamichele.casa.nucleu.Catalog
import ro.gelateriadamichele.casa.nucleu.CerereBon
import ro.gelateriadamichele.casa.nucleu.LinieBon
import ro.gelateriadamichele.casa.nucleu.ModPlata
import ro.gelateriadamichele.casa.nucleu.PlataBon
import ro.gelateriadamichele.casa.nucleu.Produs
import ro.gelateriadamichele.casa.nucleu.Vanzare

/** Rezultatul activării dispozitivului. */
data class Activare(
    val token: String,
    val dispozitivId: Long,
    val dispozitivNume: String,
    val casaNume: String,
    val locatieNume: String,
)

/** Pachetul APK aflat pe server (informativ; aplicația nu se actualizează singură). */
data class AplicatieServer(val versiune: String, val sha256: String, val url: String)

data class RaspunsPuls(
    val catalogVersiune: String?,
    val revocat: Boolean,
    val oraServer: String? = null,
    val aplicatie: AplicatieServer? = null,
)

/** Forma JSON a mesajelor schimbate cu serverul. Banii sunt mereu numere întregi de bani. */
object Contract {

    fun cerereActivare(cod: String, nume: String, model: String, versiuneApp: String): JSONObject =
        JSONObject().put("cod", cod).put("nume", nume).put("model", model).put("versiune_app", versiuneApp)

    fun activare(json: JSONObject): Activare {
        val d = json.optJSONObject("dispozitiv") ?: JSONObject()
        return Activare(
            token = json.getString("token"),
            dispozitivId = d.optLong("id"),
            dispozitivNume = d.optString("nume"),
            casaNume = json.optJSONObject("casa")?.optString("nume").orEmpty(),
            locatieNume = json.optJSONObject("locatie")?.optString("nume").orEmpty(),
        )
    }

    fun catalog(json: JSONObject): Catalog {
        val produse = json.optJSONArray("produse") ?: JSONArray()
        val plati = json.optJSONArray("plati") ?: JSONArray()
        return Catalog(
            versiune = json.opt("versiune")?.toString().orEmpty(),
            casa = numeDin(json.opt("casa")),
            locatie = numeDin(json.opt("locatie")),
            produse = (0 until produse.length()).map { i ->
                val p = produse.getJSONObject(i)
                Produs(
                    plu = p.get("plu").toString(),
                    nume = p.getString("nume"),
                    pretBani = p.getLong("pret_bani"),
                    grupaTva = p.getString("grupa_tva").uppercase(),
                    categorie = text(p, "categorie").ifBlank { "Produse" },
                    culoare = text(p, "culoare").takeIf {
                        Regex("#[0-9a-fA-F]{6}").matches(it)
                    },
                )
            },
            plati = (0 until plati.length()).map { i ->
                val p = plati.getJSONObject(i)
                ModPlata(p.getString("cod"), text(p, "nume").ifBlank { p.getString("cod") })
            },
        )
    }

    /** Textul de la cheia dată sau "" dacă lipsește ori este null. */
    private fun text(o: JSONObject, cheie: String): String = if (o.isNull(cheie)) "" else o.optString(cheie)

    /** „casa” și „locatie” pot veni ca text sau ca obiect {id, nume}. */
    private fun numeDin(v: Any?): String = when (v) {
        is JSONObject -> v.optString("nume")
        null, JSONObject.NULL -> ""
        else -> v.toString()
    }

    private fun linii(linii: List<LinieBon>, cuDetalii: Boolean): JSONArray = JSONArray().apply {
        for (l in linii) {
            val o = JSONObject()
                .put("plu", l.plu)
                .put("cantitate", Bani.formatCantitate(l.cantitateMiimi))
                .put("pret_unitar_bani", l.pretUnitarBani)
            if (cuDetalii) o.put("nume", l.nume).put("grupa_tva", l.grupaTva).put("cantitate_miimi", l.cantitateMiimi)
            put(o)
        }
    }

    fun vanzare(v: Vanzare): JSONObject = JSONObject()
        .put("uuid", v.uuid)
        .put("numar_bon", v.numarBon)
        .put("emis_la", v.emisLaIso)
        .put("linii", linii(v.linii, cuDetalii = false))
        .put("plati", JSONArray().apply {
            for (p in v.plati) put(JSONObject().put("cod", p.cod).put("suma_bani", p.sumaBani))
        })
        .put("total_bani", v.totalBani)

    fun raportZ(r: RezultatRaport, dataIso: String, bonuri: Int, numerarBani: Long? = null, cardBani: Long? = null): JSONObject = JSONObject()
        .put("numar_z", r.numar)
        .put("data", dataIso)
        .put("total_bani", r.totalBani)
        .put("pe_grupe", JSONArray().apply {
            for ((grupa, suma) in r.peGrupe) {
                // Serverul acceptă grupele A–G.
                if (suma != 0L && grupa in "A".."G") put(JSONObject().put("grupa_tva", grupa).put("total_bani", suma))
            }
        })
        .put("bonuri", bonuri)
        .apply {
            // Opționale: doar dacă au putut fi citite de la aparat.
            if (numerarBani != null) put("numerar_bani", numerarBani)
            if (cardBani != null) put("card_bani", cardBani)
        }

    fun puls(versiuneApp: String, imprimantaConectata: Boolean, stareImprimanta: String, baterie: Int?): JSONObject =
        JSONObject()
            .put("versiune_app", versiuneApp)
            .put("imprimanta", JSONObject().put("conectata", imprimantaConectata).put("stare", stareImprimanta))
            .put("baterie", baterie ?: JSONObject.NULL)

    fun raspunsPuls(json: JSONObject) = RaspunsPuls(
        catalogVersiune = json.opt("catalog_versiune")?.takeIf { it != JSONObject.NULL }?.toString(),
        revocat = json.optBoolean("revocat", false),
        oraServer = text(json, "ora_server").ifBlank { null },
        aplicatie = json.optJSONObject("aplicatie")?.let {
            AplicatieServer(text(it, "versiune"), text(it, "sha256"), text(it, "url"))
        },
    )

    // --- Bonul în lucru, salvat local (nu pleacă la server) ---

    fun bonInCurs(b: BonInCurs): JSONObject = JSONObject()
        .put("uuid", b.cerere.uuid)
        .put("linii", linii(b.cerere.linii, cuDetalii = true))
        .put("plati", JSONArray().apply {
            for (p in b.cerere.plati) {
                put(JSONObject().put("cod", p.cod).put("suma_bani", p.sumaBani).put("primit_bani", p.primitBani))
            }
        })
        .put("stadiu", b.stadiu.name)
        .put("numar_inainte", b.numarInainte ?: JSONObject.NULL)
        .put("numar_asteptat", b.numarAsteptat ?: JSONObject.NULL)
        .put("rest_client_bani", b.restClientBani)

    fun bonInCurs(json: JSONObject): BonInCurs {
        val l = json.getJSONArray("linii")
        val p = json.getJSONArray("plati")
        return BonInCurs(
            cerere = CerereBon(
                uuid = json.getString("uuid"),
                linii = (0 until l.length()).map { i ->
                    val o = l.getJSONObject(i)
                    LinieBon(
                        plu = o.getString("plu"),
                        nume = o.optString("nume"),
                        grupaTva = o.optString("grupa_tva"),
                        pretUnitarBani = o.getLong("pret_unitar_bani"),
                        cantitateMiimi = o.getLong("cantitate_miimi"),
                    )
                },
                plati = (0 until p.length()).map { i ->
                    val o = p.getJSONObject(i)
                    PlataBon(o.getString("cod"), o.getLong("suma_bani"), o.optLong("primit_bani", o.getLong("suma_bani")))
                },
            ),
            stadiu = StadiuBon.valueOf(json.getString("stadiu")),
            numarInainte = if (json.isNull("numar_inainte")) null else json.getLong("numar_inainte"),
            numarAsteptat = if (json.isNull("numar_asteptat")) null else json.getLong("numar_asteptat"),
            restClientBani = json.optLong("rest_client_bani"),
        )
    }
}
