package ro.gelateriadamichele.casa.ui

import android.app.Activity
import android.os.Bundle
import android.view.Gravity
import ro.gelateriadamichele.casa.App
import ro.gelateriadamichele.casa.Chiosc
import ro.gelateriadamichele.casa.ui.Ui.margini

/**
 * Serverul a revocat dispozitivul: nu se mai vinde de pe această tabletă. De aici tableta poate
 * fi scoasă din modul chioșc, ca să poată fi refolosită (ieșirea documentată din chioșc).
 */
class RevocatActivity : Activity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val c = this
        val radacina = Ui.vertical(c).apply { setBackgroundColor(Ui.BLEUMARIN); gravity = Gravity.CENTER }
        val card = Ui.card(c).apply { setPadding(Ui.dp(c, 36), Ui.dp(c, 30), Ui.dp(c, 36), Ui.dp(c, 30)) }
        card.addView(Ui.text(c, "Dispozitiv revocat", 30f, Ui.ROSU, gros = true))
        card.addView(
            Ui.text(c, "Administratorul a revocat această tabletă din panoul de administrare. De pe ea nu se mai pot emite bonuri prin aplicație.", 18f),
            Ui.lp().margini(c, sus = 12),
        )
        val netrimise = App.bazaDate(c).numarNetrimise()
        if (netrimise > 0) {
            card.addView(
                Ui.text(c, "Atenție: $netrimise vânzări emise fiscal nu au ajuns încă la server. Anunțați administratorul ÎNAINTE de a elibera sau reseta tableta — " +
                    "pentru a le trimite, tableta trebuie activată din nou cu un cod nou.", 16f, Ui.ROSU, gros = true),
                Ui.lp().margini(c, sus = 14),
            )
            card.addView(Ui.buton(c, "Activează din nou cu un cod nou", Ui.ALB, Ui.BLEUMARIN, contur = Ui.BLEUMARIN) {
                val s = App.setari(c)
                s.revocat = false
                s.reactivareNecesara = true
                startActivity(android.content.Intent(c, ActivareActivity::class.java))
                finish()
            }, Ui.lp().margini(c, sus = 12))
        }
        val proprietar = Chiosc.esteProprietar(c)
        card.addView(
            Ui.text(c, if (proprietar) "„Eliberează tableta” scoate modul chioșc și dreptul aplicației de a administra tableta. După aceea tableta poate fi folosită normal sau resetată."
            else "Aplicația nu administrează această tabletă (mod chioșc inactiv).", 15f, Ui.GRI),
            Ui.lp().margini(c, sus = 18),
        )
        if (proprietar) {
            card.addView(Ui.buton(c, "Eliberează tableta", Ui.ROSU) {
                Ui.mesaj(c, "Eliberați tableta?", "Tableta iese din modul chioșc și aplicația nu o mai administrează. Pentru a o folosi din nou la casă va trebui resetată și provizionată cu un cod QR nou.",
                    culoare = Ui.ROSU, butonPrincipal = "Eliberează", butonSecundar = "Renunță") {
                    Chiosc.elibereaza(c)
                    recreate()
                }
            }, Ui.lp().margini(c, sus = 12))
        }
        radacina.addView(card, Ui.lp(Ui.dp(c, 640), Ui.WRAP))
        setContentView(radacina)
    }

    override fun onResume() {
        super.onResume()
        if (!App.setari(this).revocat) finish()
    }

    @Deprecated("Fără ieșire din ecranul de revocare")
    override fun onBackPressed() {}
}
