package ro.gelateriadamichele.casa.ui

import android.app.Activity
import android.content.Intent
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.text.InputType
import android.view.Gravity
import android.widget.EditText
import android.widget.ScrollView
import android.widget.TextView
import ro.gelateriadamichele.casa.App
import ro.gelateriadamichele.casa.BuildConfig
import ro.gelateriadamichele.casa.Chiosc
import ro.gelateriadamichele.casa.Sincronizare
import ro.gelateriadamichele.casa.server.ClientApi
import ro.gelateriadamichele.casa.server.ExceptieApi
import ro.gelateriadamichele.casa.ui.Ui.margini
import java.io.IOException

/**
 * Activarea tabletei: adresa serverului + codul de 8 cifre generat în panoul de administrare.
 * După provizionarea prin QR, ambele vin completate și activarea pornește singură.
 */
class ActivareActivity : Activity() {
    private lateinit var campServer: EditText
    private lateinit var campCod: EditText
    private lateinit var campNume: EditText
    private lateinit var stare: TextView
    private lateinit var buton: TextView
    private val principal = Handler(Looper.getMainLooper())
    private var inLucru = false
    private var incercariAutomate = 0

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val c = this
        val setari = App.setari(c)
        val radacina = Ui.vertical(c).apply { setBackgroundColor(Ui.BLEUMARIN); gravity = Gravity.CENTER }
        val card = Ui.card(c).apply { setPadding(Ui.dp(c, 36), Ui.dp(c, 30), Ui.dp(c, 36), Ui.dp(c, 30)) }
        card.addView(Ui.text(c, "GELATERIA DA MICHELE", 13f, Ui.AURIU, gros = true).apply { letterSpacing = 0.18f })
        card.addView(Ui.text(c, if (setari.reactivareNecesara) "Reactivarea tabletei" else "Activarea tabletei", 28f, Ui.BLEUMARIN, gros = true), Ui.lp().margini(c, sus = 4))
        card.addView(
            Ui.text(c, "Introduceți codul de activare de 8 cifre generat în panoul de administrare (valabil 15 minute).", 16f, Ui.GRI),
            Ui.lp().margini(c, sus = 8, jos = 18),
        )
        campServer = Ui.camp(c, "Adresa serverului (https://…)", setari.server, InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_URI)
        campCod = Ui.camp(c, "Cod de activare", setari.codProvizionare, InputType.TYPE_CLASS_NUMBER).apply {
            filters = arrayOf(android.text.InputFilter.LengthFilter(10))
        }
        campNume = Ui.camp(c, "Numele tabletei (ex. Tabletă Piața Teatrului)", setari.dispozitivNume.ifBlank { "Tabletă " + Build.MODEL }).apply {
            filters = arrayOf(android.text.InputFilter.LengthFilter(80))
        }
        card.addView(campServer)
        card.addView(campCod, Ui.lp().margini(c, sus = 12))
        card.addView(campNume, Ui.lp().margini(c, sus = 12))
        stare = Ui.text(c, "", 16f, Ui.ROSU)
        card.addView(stare, Ui.lp().margini(c, sus = 14))
        buton = Ui.buton(c, "Activează", sp = 20f) { activeaza(automat = false) }
        card.addView(buton, Ui.lp().margini(c, sus = 14))
        if (!Chiosc.esteProprietar(c)) {
            card.addView(Ui.text(c, "Mod chioșc inactiv — aplicația nu este proprietarul dispozitivului.", 13f, Ui.GRI), Ui.lp().margini(c, sus = 14))
        }
        radacina.addView(ScrollView(c).apply { addView(card) }, Ui.lp(Ui.dp(c, 620), Ui.WRAP))
        setContentView(radacina)
    }

    override fun onResume() {
        super.onResume()
        Chiosc.blocheaza(this)
        val setari = App.setari(this)
        if (setari.esteActivat && !setari.reactivareNecesara) { finish(); return }
        // Date venite prin QR: încercăm singuri, și reîncercăm cât timp nu este internet.
        if (setari.server.isNotBlank() && setari.codProvizionare.isNotBlank() && incercariAutomate == 0) activeaza(automat = true)
    }

    override fun onPause() {
        super.onPause()
        principal.removeCallbacksAndMessages(null)
    }

    @Deprecated("Fără ieșire din ecranul de activare în modul chioșc")
    override fun onBackPressed() {
        if (App.setari(this).reactivareNecesara) super.onBackPressed()
    }

    private fun activeaza(automat: Boolean) {
        if (inLucru) return
        val setari = App.setari(this)
        val server = try {
            ClientApi.normalizeazaServer(campServer.text.toString(), BuildConfig.DEBUG)
        } catch (e: IllegalArgumentException) {
            arata(e.message ?: "Adresă nevalidă", true); return
        }
        val cod = campCod.text.toString().filter { it.isDigit() }
        if (cod.length != 8) { arata("Codul de activare are 8 cifre.", true); return }
        val nume = campNume.text.toString().trim().ifBlank { "Tabletă " + Build.MODEL }
        inLucru = true
        if (automat) incercariAutomate++
        Ui.activeaza(buton, false)
        arata("Se activează…", false)
        Thread {
            val rezultat = try {
                val a = ClientApi(server) { null }.activeaza(cod, nume, (Build.MANUFACTURER + " " + Build.MODEL).take(120), BuildConfig.VERSION_NAME)
                Result.success(a)
            } catch (e: Exception) {
                Result.failure(e)
            }
            principal.post {
                inLucru = false
                Ui.activeaza(buton, true)
                rezultat.onSuccess { a ->
                    setari.server = server
                    setari.token = a.token
                    setari.dispozitivNume = a.dispozitivNume.ifBlank { nume }
                    setari.casaNume = a.casaNume
                    setari.locatieNume = a.locatieNume
                    setari.codProvizionare = ""
                    setari.reactivareNecesara = false
                    setari.revocat = false
                    Sincronizare.acum(fortat = true)
                    startActivity(Intent(this, PosActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP))
                    finish()
                }
                rezultat.onFailure { e ->
                    when {
                        e is ExceptieApi && e.status == 422 -> {
                            setari.codProvizionare = ""
                            arata("Cod greșit, expirat sau deja folosit. Generați un cod nou în panoul de administrare.", true)
                        }
                        e is ExceptieApi -> arata(e.message ?: "Serverul a răspuns cu o eroare (${e.status}).", true)
                        e is IOException -> {
                            arata("Nu se poate ajunge la server. Verificați legătura la internet (Wi-Fi)." + if (automat) " Se reîncearcă automat." else "", true)
                            if (automat && incercariAutomate < 30) principal.postDelayed({ activeaza(automat = true) }, 10_000)
                        }
                        else -> arata("Activarea nu a reușit: " + (e.message ?: e.javaClass.simpleName), true)
                    }
                }
            }
        }.start()
    }

    private fun arata(text: String, eroare: Boolean) {
        stare.text = text
        stare.setTextColor(if (eroare) Ui.ROSU else Ui.GRI)
    }
}
