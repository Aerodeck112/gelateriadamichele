package ro.gelateriadamichele.casa

import android.content.ContentValues
import android.content.Context
import android.database.Cursor
import android.database.sqlite.SQLiteDatabase
import android.database.sqlite.SQLiteOpenHelper
import org.json.JSONObject
import ro.gelateriadamichele.casa.datecs.BonInCurs
import ro.gelateriadamichele.casa.datecs.JurnalBon
import ro.gelateriadamichele.casa.nucleu.Vanzare
import ro.gelateriadamichele.casa.server.Contract
import ro.gelateriadamichele.casa.server.ElementCoada
import ro.gelateriadamichele.casa.server.StocareCoada
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

/**
 * Baza de date locală: coada de trimitere către server și bonul aflat în lucru.
 * Vânzările trimise se păstrează 60 de zile (pentru verificări), apoi se șterg.
 */
class BazaDate(context: Context) :
    SQLiteOpenHelper(context, "casa.db", null, 2), StocareCoada, JurnalBon {

    override fun onCreate(db: SQLiteDatabase) {
        db.execSQL(
            """CREATE TABLE coada (
                uuid TEXT PRIMARY KEY NOT NULL,
                tip TEXT NOT NULL,
                payload TEXT NOT NULL,
                creat_la INTEGER NOT NULL,
                incercari INTEGER NOT NULL DEFAULT 0,
                urmatoarea INTEGER NOT NULL DEFAULT 0,
                eroare TEXT,
                trimis_la INTEGER,
                respins INTEGER NOT NULL DEFAULT 0
            )""",
        )
        db.execSQL("CREATE INDEX coada_netrimise ON coada (trimis_la, urmatoarea)")
        db.execSQL("CREATE TABLE bon_in_curs (id INTEGER PRIMARY KEY CHECK (id = 1), json TEXT NOT NULL)")
        creeazaJurnalNumerar(db)
    }

    private fun creeazaJurnalNumerar(db: SQLiteDatabase) {
        db.execSQL(
            """CREATE TABLE IF NOT EXISTS jurnal_numerar (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                la INTEGER NOT NULL,
                suma_bani INTEGER NOT NULL,
                in_sertar_bani INTEGER,
                nota TEXT
            )""",
        )
    }

    override fun onUpgrade(db: SQLiteDatabase, vechi: Int, nou: Int) {
        // NU se șterg niciodată tabelele (conțin vânzări netrimise); doar se adaugă.
        if (vechi < 2) creeazaJurnalNumerar(db)
    }

    // --- coada de trimitere ---

    private fun valori(e: ElementCoada) = ContentValues().apply {
        put("uuid", e.uuid); put("tip", e.tip); put("payload", e.payload); put("creat_la", e.creatLa)
        put("incercari", e.incercari); put("urmatoarea", e.urmatoareaIncercare)
        put("eroare", e.ultimaEroare); put("trimis_la", e.trimisLa); put("respins", if (e.respins) 1 else 0)
    }

    private fun element(c: Cursor) = ElementCoada(
        uuid = c.getString(0), tip = c.getString(1), payload = c.getString(2), creatLa = c.getLong(3),
        incercari = c.getInt(4), urmatoareaIncercare = c.getLong(5),
        ultimaEroare = if (c.isNull(6)) null else c.getString(6),
        trimisLa = if (c.isNull(7)) null else c.getLong(7), respins = c.getInt(8) != 0,
    )

    private val coloane = arrayOf("uuid", "tip", "payload", "creat_la", "incercari", "urmatoarea", "eroare", "trimis_la", "respins")

    override fun adauga(element: ElementCoada): Boolean =
        writableDatabase.insertWithOnConflict("coada", null, valori(element), SQLiteDatabase.CONFLICT_IGNORE) != -1L

    override fun scadente(acum: Long): List<ElementCoada> = lista("trimis_la IS NULL AND urmatoarea <= ?", arrayOf(acum.toString()), "creat_la ASC", "100")

    /** Tot ce nu a ajuns încă la server (pentru ecranul de Setări). */
    fun netrimise(): List<ElementCoada> = lista("trimis_la IS NULL", null, "creat_la ASC", "200")

    private fun lista(unde: String, argumente: Array<String>?, ordine: String, limita: String): List<ElementCoada> =
        readableDatabase.query("coada", coloane, unde, argumente, null, null, ordine, limita).use { c ->
            buildList { while (c.moveToNext()) add(element(c)) }
        }

    override fun marcheazaTrimis(uuid: String, la: Long) {
        writableDatabase.update("coada", ContentValues().apply { put("trimis_la", la); putNull("eroare"); put("respins", 0) }, "uuid = ?", arrayOf(uuid))
        // Curățenie: vânzările confirmate de server mai vechi de 60 de zile.
        writableDatabase.delete("coada", "trimis_la IS NOT NULL AND trimis_la < ?", arrayOf((la - 60L * 24 * 3600 * 1000).toString()))
    }

    override fun marcheazaEsec(uuid: String, eroare: String, urmatoareaIncercare: Long, respins: Boolean) {
        writableDatabase.execSQL(
            "UPDATE coada SET incercari = incercari + 1, eroare = ?, urmatoarea = ?, respins = ? WHERE uuid = ?",
            arrayOf<Any>(eroare.take(500), urmatoareaIncercare, if (respins) 1 else 0, uuid),
        )
    }

    override fun numarNetrimise(tip: String?): Int {
        val sql = "SELECT COUNT(*) FROM coada WHERE trimis_la IS NULL" + if (tip != null) " AND tip = ?" else ""
        return readableDatabase.rawQuery(sql, if (tip != null) arrayOf(tip) else null).use { c ->
            if (c.moveToFirst()) c.getInt(0) else 0
        }
    }

    /** Câte bonuri a emis aplicația după momentul dat (rezervă pentru câmpul „bonuri” din Raportul Z). */
    fun bonuriDupa(moment: Long): Int =
        readableDatabase.rawQuery("SELECT COUNT(*) FROM coada WHERE tip = ? AND creat_la > ?", arrayOf(ElementCoada.TIP_VANZARE, moment.toString())).use { c ->
            if (c.moveToFirst()) c.getInt(0) else 0
        }

    fun adaugaRaportZ(numar: Int, payload: JSONObject): Boolean =
        adauga(ElementCoada("raport-z-$numar", ElementCoada.TIP_RAPORT_Z, payload.toString(), System.currentTimeMillis()))

    // --- jurnalul local al intrărilor/ieșirilor de numerar (nu se trimite la server) ---

    class MiscareNumerar(val la: Long, val sumaBani: Long, val inSertarBani: Long?, val nota: String?)

    fun adaugaMiscareNumerar(sumaBani: Long, inSertarBani: Long?, nota: String?) {
        writableDatabase.insert("jurnal_numerar", null, ContentValues().apply {
            put("la", System.currentTimeMillis()); put("suma_bani", sumaBani)
            if (inSertarBani != null) put("in_sertar_bani", inSertarBani)
            if (nota != null) put("nota", nota)
        })
    }

    fun miscariNumerar(limita: Int = 20): List<MiscareNumerar> =
        readableDatabase.rawQuery("SELECT la, suma_bani, in_sertar_bani, nota FROM jurnal_numerar ORDER BY id DESC LIMIT $limita", null).use { c ->
            buildList {
                while (c.moveToNext()) add(MiscareNumerar(c.getLong(0), c.getLong(1), if (c.isNull(2)) null else c.getLong(2), if (c.isNull(3)) null else c.getString(3)))
            }
        }

    // --- bonul în lucru ---

    override fun citeste(): BonInCurs? =
        readableDatabase.rawQuery("SELECT json FROM bon_in_curs WHERE id = 1", null).use { c ->
            if (c.moveToFirst()) Contract.bonInCurs(JSONObject(c.getString(0))) else null
        }

    override fun salveaza(bon: BonInCurs) {
        writableDatabase.insertWithOnConflict(
            "bon_in_curs", null,
            ContentValues().apply { put("id", 1); put("json", Contract.bonInCurs(bon).toString()) },
            SQLiteDatabase.CONFLICT_REPLACE,
        )
    }

    override fun sterge() {
        writableDatabase.delete("bon_in_curs", null, null)
    }

    /**
     * Aparatul a confirmat închiderea bonului: vânzarea intră în coada de trimitere și bonul în
     * lucru dispare, în ACEEAȘI tranzacție. Dacă uuid-ul există deja, nu se dublează.
     */
    override fun confirmaEmis(bon: BonInCurs, numarBon: Long) {
        val acum = System.currentTimeMillis()
        val vanzare = Vanzare(
            uuid = bon.cerere.uuid,
            numarBon = numarBon.toString(),
            emisLaIso = SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ssXXX", Locale.US).format(Date(acum)),
            linii = bon.cerere.linii,
            plati = bon.cerere.plati,
            totalBani = bon.cerere.totalBani,
        )
        val db = writableDatabase
        db.beginTransaction()
        try {
            db.insertWithOnConflict(
                "coada", null,
                valori(ElementCoada(vanzare.uuid, ElementCoada.TIP_VANZARE, Contract.vanzare(vanzare).toString(), acum)),
                SQLiteDatabase.CONFLICT_IGNORE,
            )
            db.delete("bon_in_curs", null, null)
            db.setTransactionSuccessful()
        } finally {
            db.endTransaction()
        }
    }
}
