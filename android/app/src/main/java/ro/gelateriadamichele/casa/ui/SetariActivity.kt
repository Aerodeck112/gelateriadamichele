package ro.gelateriadamichele.casa.ui

import android.app.Activity
import android.app.AlertDialog
import android.content.Intent
import android.graphics.Typeface
import android.os.Build
import android.os.Bundle
import android.provider.Settings
import android.text.InputType
import android.view.Gravity
import android.view.WindowManager
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import android.widget.Toast
import ro.gelateriadamichele.casa.App
import ro.gelateriadamichele.casa.BuildConfig
import ro.gelateriadamichele.casa.Chiosc
import ro.gelateriadamichele.casa.ExceptieConectare
import ro.gelateriadamichele.casa.Imprimanta
import ro.gelateriadamichele.casa.Setari
import ro.gelateriadamichele.casa.Sincronizare
import ro.gelateriadamichele.casa.datecs.CasaDeMarcat
import ro.gelateriadamichele.casa.datecs.ConfigOperator
import ro.gelateriadamichele.casa.datecs.DialectX
import ro.gelateriadamichele.casa.datecs.EmitereBon
import ro.gelateriadamichele.casa.nucleu.Bani
import ro.gelateriadamichele.casa.server.Contract
import ro.gelateriadamichele.casa.ui.Ui.margini
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

/**
 * Setări și diagnostic (după codul de service): alegerea și testarea casei de marcat, datele
 * operatorului, legătura cu serverul, informații despre aplicație și tabletă.
 */
class SetariActivity : Activity() {
    private lateinit var aparatAles: TextView
    private lateinit var rezultatTest: TextView
    private lateinit var stareServer: TextView
    private lateinit var campOperator: EditText
    private lateinit var campParola: EditText
    private lateinit var campCasa: EditText
    private lateinit var campTva: EditText
    private lateinit var campPlati: EditText
    private lateinit var campTimeout: EditText
    private val laSincronizare: () -> Unit = { arataStareServer() }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
        val c = this
        val setari = App.setari(c)
        val radacina = Ui.vertical(c).apply { setBackgroundColor(Ui.ALB_CALD) }

        val antet = Ui.orizontal(c).apply { setBackgroundColor(Ui.BLEUMARIN); setPadding(Ui.dp(c, 16), Ui.dp(c, 10), Ui.dp(c, 16), Ui.dp(c, 10)) }
        antet.addView(Ui.buton(c, "‹  Înapoi la vânzare", Ui.BLEUMARIN_DESCHIS, Ui.ALB, 16f) { finish() }.apply { minHeight = Ui.dp(c, 48) }, Ui.lp(Ui.WRAP, Ui.WRAP))
        antet.addView(Ui.text(c, "Setări și diagnostic", 20f, Ui.ALB, gros = true), Ui.lp(0, Ui.WRAP, 1f).margini(c, stanga = 20))
        radacina.addView(antet)

        val coloane = Ui.orizontal(c).apply { gravity = Gravity.TOP; setPadding(Ui.dp(c, 20), Ui.dp(c, 16), Ui.dp(c, 8), Ui.dp(c, 24)) }
        val stanga = Ui.vertical(c)
        val dreapta = Ui.vertical(c)
        coloane.addView(stanga, Ui.lp(0, Ui.WRAP, 1f).margini(c, dreapta = 12))
        coloane.addView(dreapta, Ui.lp(0, Ui.WRAP, 1f).margini(c, dreapta = 12))
        radacina.addView(ScrollView(c).apply { addView(coloane) }, Ui.lp(Ui.MATCH, 0, 1f))

        // ---- Casa de marcat ----
        val casa = sectiune(stanga, "Casa de marcat (Datecs DP-25, Bluetooth)")
        aparatAles = Ui.text(c, "", 17f, Ui.CERNEALA, gros = true)
        casa.addView(aparatAles)
        casa.addView(Ui.text(c, "Aparatul trebuie mai întâi asociat (împerecheat) în setările Bluetooth ale tabletei.", 14f, Ui.GRI), Ui.lp().margini(c, sus = 4))
        val rand1 = Ui.orizontal(c)
        rand1.addView(mic("Alege aparatul") { alegeAparat() }, Ui.lp(0, Ui.WRAP, 1f).margini(c, dreapta = 8))
        rand1.addView(mic("Setări Bluetooth", secundar = true) { deschideBluetooth() }, Ui.lp(0, Ui.WRAP, 1f))
        casa.addView(rand1, Ui.lp().margini(c, sus = 12))
        val rand2 = Ui.orizontal(c)
        rand2.addView(mic("Test conexiune") { testConexiune() }, Ui.lp(0, Ui.WRAP, 1f).margini(c, dreapta = 8))
        rand2.addView(mic("Bon nefiscal de probă") { bonDeProba() }, Ui.lp(0, Ui.WRAP, 1f))
        casa.addView(rand2, Ui.lp().margini(c, sus = 8))
        val rand3 = Ui.orizontal(c)
        rand3.addView(mic("Anulează bonul deschis", secundar = true) { anuleazaBon() }, Ui.lp(0, Ui.WRAP, 1f).margini(c, dreapta = 8))
        rand3.addView(mic("Jurnal tehnic (hex)", secundar = true) { arataJurnal() }, Ui.lp(0, Ui.WRAP, 1f))
        casa.addView(rand3, Ui.lp().margini(c, sus = 8))
        rezultatTest = Ui.text(c, "Testul de conexiune și bonul nefiscal de probă NU emit nimic fiscal.", 15f, Ui.GRI).apply {
            background = Ui.fond(Ui.ALB_CALD, 10, c, Ui.LINIE)
            setPadding(Ui.dp(c, 12), Ui.dp(c, 10), Ui.dp(c, 12), Ui.dp(c, 10))
            setTextIsSelectable(true)
        }
        casa.addView(rezultatTest, Ui.lp().margini(c, sus = 12))

        // ---- Operator ----
        val op = sectiune(stanga, "Operatorul de pe casa de marcat")
        val cfg = setari.configOperator
        op.addView(Ui.text(c, "Valorile se iau din programarea casei de marcat (de la tehnicianul de service). Parola nu este cunoscută de aplicație până nu o introduceți aici.", 14f, Ui.GRI))
        campOperator = campCuEticheta(op, "Cod operator (1–30)", cfg.codOperator, InputType.TYPE_CLASS_NUMBER)
        campParola = campCuEticheta(op, "Parola operatorului (cifre)", cfg.parolaOperator, InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_VARIATION_PASSWORD)
        campCasa = campCuEticheta(op, "Număr casă / punct de vânzare", cfg.numarCasa, InputType.TYPE_CLASS_NUMBER)
        campTva = campCuEticheta(op, "Coduri TVA: grupa din catalog = codul aparatului", Setari.inText(cfg.grupeTva), InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_FLAG_NO_SUGGESTIONS)
        campPlati = campCuEticheta(op, "Coduri de plată: numerar = …, card = …", Setari.inText(cfg.coduriPlata), InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_FLAG_NO_SUGGESTIONS)
        campTimeout = campCuEticheta(op, "Așteptare răspuns înainte de retransmitere (ms, 300–5000)", setari.timeoutMs.toString(), InputType.TYPE_CLASS_NUMBER)
        op.addView(mic("Salvează datele operatorului") { salveazaOperator() }, Ui.lp().margini(c, sus = 12))

        // ---- Server ----
        val server = sectiune(dreapta, "Serverul")
        stareServer = Ui.text(c, "", 15f, Ui.CERNEALA).apply { setLineSpacing(0f, 1.2f); setTextIsSelectable(true) }
        server.addView(stareServer)
        val rand4 = Ui.orizontal(c)
        rand4.addView(mic("Sincronizează acum") {
            Toast.makeText(c, "Se sincronizează…", Toast.LENGTH_SHORT).show()
            Sincronizare.acum(fortat = true) { arataStareServer(); Toast.makeText(c, Sincronizare.ultimaEroare ?: "Sincronizare reușită", Toast.LENGTH_LONG).show() }
        }, Ui.lp(0, Ui.WRAP, 1f).margini(c, dreapta = 8))
        rand4.addView(mic("Vânzări netrimise", secundar = true) { arataNetrimise() }, Ui.lp(0, Ui.WRAP, 1f))
        server.addView(rand4, Ui.lp().margini(c, sus = 12))
        val rand5 = Ui.orizontal(c)
        rand5.addView(mic("Retrimite ultimul Raport Z", secundar = true) { retrimiteUltimulZ() }, Ui.lp(0, Ui.WRAP, 1f).margini(c, dreapta = 8))
        rand5.addView(mic("Reactivează tableta", secundar = true) {
            Ui.mesaj(c, "Reactivați tableta?", "Aveți nevoie de un cod nou de activare din panoul de administrare. Vânzările netrimise rămân pe tabletă și se trimit după reactivare.",
                butonPrincipal = "Continuă", butonSecundar = "Renunță") {
                setari.reactivareNecesara = true
                startActivity(Intent(c, ActivareActivity::class.java))
            }
        }, Ui.lp(0, Ui.WRAP, 1f))
        server.addView(rand5, Ui.lp().margini(c, sus = 8))

        // ---- Despre ----
        val despre = sectiune(dreapta, "Aplicația și tableta")
        despre.addView(Ui.text(c, buildString {
            append("Aplicație: ").append(BuildConfig.VERSION_NAME).append(" (").append(BuildConfig.VERSION_CODE).append(if (BuildConfig.DEBUG) ", versiune de test" else "").append(")\n")
            if (setari.aplicatiePeServer.isNotBlank()) append("Versiunea de pe server: ").append(setari.aplicatiePeServer).append('\n')
            val stareActualizare = ro.gelateriadamichele.casa.Actualizare.stare
            if (stareActualizare != ro.gelateriadamichele.casa.Actualizare.Stare.NIMIC) {
                append("Actualizare: ").append(ro.gelateriadamichele.casa.Actualizare.mesaj).append('\n')
            } else if (setari.aplicatiePeServer.isNotBlank() && setari.aplicatiePeServer.trim() != BuildConfig.VERSION_NAME) {
                append(if (Chiosc.esteProprietar(c)) "Versiune nouă disponibilă: se descarcă și se instalează automat.\n"
                else "Versiune nouă disponibilă. Fără modul chioșc, aplicația nu se poate actualiza singură: instalați manual noul APK.\n")
            }
            append("Tabletă: ").append(Build.MANUFACTURER).append(' ').append(Build.MODEL).append(", Android ").append(Build.VERSION.RELEASE).append('\n')
            append("Nume în panou: ").append(setari.dispozitivNume.ifBlank { "—" }).append('\n')
            append("Mod chioșc: ").append(if (Chiosc.esteProprietar(c)) "activ (aplicația administrează tableta)" else "inactiv")
        }, 15f).apply { setLineSpacing(0f, 1.2f) })
        val rand6 = Ui.orizontal(c)
        rand6.addView(mic("Schimbă codul de service", secundar = true) { schimbaCodul() }, Ui.lp(0, Ui.WRAP, 1f).margini(c, dreapta = 8))
        if (Chiosc.esteProprietar(c)) {
            rand6.addView(mic("Ieșire temporară din chioșc", secundar = true) {
                Chiosc.deblocheazaTemporar(c)
                Toast.makeText(c, "Blocarea a fost scoasă până la revenirea în ecranul de vânzare.", Toast.LENGTH_LONG).show()
            }, Ui.lp(0, Ui.WRAP, 1f))
        }
        despre.addView(rand6, Ui.lp().margini(c, sus = 12))

        setContentView(radacina)
    }

    override fun onResume() {
        super.onResume()
        arataAparat()
        arataStareServer()
        Sincronizare.asculta(laSincronizare)
    }

    override fun onPause() {
        super.onPause()
        Sincronizare.nuMaiAsculta(laSincronizare)
    }

    // ---------------------------------------------------------------- elemente

    private fun sectiune(parinte: LinearLayout, titlu: String): LinearLayout {
        val card = Ui.card(this)
        card.addView(Ui.text(this, titlu, 19f, Ui.BLEUMARIN, gros = true), Ui.lp().margini(this, jos = 10))
        parinte.addView(card, Ui.lp().margini(this, jos = 16))
        return card
    }

    private fun mic(eticheta: String, secundar: Boolean = false, actiune: () -> Unit): TextView =
        Ui.buton(this, eticheta, if (secundar) Ui.ALB else Ui.BLEUMARIN, if (secundar) Ui.BLEUMARIN else Ui.ALB, 16f, if (secundar) Ui.BLEUMARIN else null, actiune)

    private fun campCuEticheta(parinte: LinearLayout, eticheta: String, valoare: String, tip: Int): EditText {
        parinte.addView(Ui.text(this, eticheta, 13f, Ui.GRI, gros = true), Ui.lp().margini(this, sus = 12, jos = 4))
        return Ui.camp(this, "", valoare, tip).also { parinte.addView(it) }
    }

    private fun arataAparat() {
        val s = App.setari(this)
        aparatAles.text = if (s.imprimantaMac.isEmpty()) "Niciun aparat ales" else "${s.imprimantaNume.ifBlank { "Aparat" }}  ·  ${s.imprimantaMac}"
    }

    private fun arataStareServer() {
        val s = App.setari(this)
        val baza = App.bazaDate(this)
        val catalog = s.citesteCatalog()
        stareServer.text = buildString {
            append("Adresă: ").append(s.server.ifBlank { "—" }).append('\n')
            append("Locație: ").append(s.locatieNume.ifBlank { "—" }).append("  ·  Casă: ").append(s.casaNume.ifBlank { "—" }).append('\n')
            append("Catalog: ").append(if (catalog == null) "nedescărcat" else "${catalog.produse.size} produse (versiunea ${catalog.versiune})").append('\n')
            append("De trimis: ").append(baza.numarNetrimise()).append(" (din care marcate de server pentru verificare: ").append(baza.netrimise().count { it.respins }).append(")\n")
            append("Ultima legătură reușită: ").append(if (Sincronizare.ultimaReusita == 0L) "—" else SimpleDateFormat("dd.MM.yyyy HH:mm:ss", Locale.US).format(Date(Sincronizare.ultimaReusita)))
            Sincronizare.ultimaEroare?.let { append("\nUltima eroare: ").append(it) }
            if (s.reactivareNecesara) append("\nServerul nu mai recunoaște tableta: este nevoie de reactivare.")
        }
    }

    private fun arata(text: String, eroare: Boolean = false) {
        rezultatTest.text = text
        rezultatTest.setTextColor(if (eroare) Ui.ROSU else Ui.CERNEALA)
    }

    private fun eroare(e: Throwable): String =
        (if (e is ExceptieConectare) e.message ?: "" else EmitereBon.mesajPentru(e)) + "\n[" + EmitereBon.detaliu(e) + "]"

    // ---------------------------------------------------------------- casa de marcat

    private fun alegeAparat() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S && !Imprimanta.arePermisiune(this)) {
            requestPermissions(arrayOf(android.Manifest.permission.BLUETOOTH_CONNECT), 2)
            return
        }
        val aparate = Imprimanta.asociate(this)
        if (aparate.isEmpty()) {
            Ui.mesaj(this, "Niciun aparat asociat", "Porniți Bluetooth și asociați (împerecheați) casa de marcat din „Setări Bluetooth”, apoi reveniți aici.",
                butonPrincipal = "Setări Bluetooth", butonSecundar = "Închide") { deschideBluetooth() }
            return
        }
        AlertDialog.Builder(this)
            .setTitle("Alegeți casa de marcat")
            .setItems(aparate.map { "${it.first}\n${it.second}" }.toTypedArray()) { _, i ->
                val s = App.setari(this)
                s.imprimantaNume = aparate[i].first
                s.imprimantaMac = aparate[i].second
                Imprimanta.deconecteaza()
                arataAparat()
                arata("Aparat ales. Apăsați „Test conexiune”.")
            }
            .setNegativeButton("Renunță", null)
            .show()
    }

    private fun deschideBluetooth() {
        try {
            startActivity(Intent(Settings.ACTION_BLUETOOTH_SETTINGS))
        } catch (_: Exception) {
            Toast.makeText(this, "Setările Bluetooth nu pot fi deschise de aici.", Toast.LENGTH_LONG).show()
        }
    }

    private fun <T> cuCasa(mesaj: String, operatie: (CasaDeMarcat) -> T, gata: (T) -> Unit) {
        val asteptare = Ui.asteptare(this, mesaj)
        Imprimanta.ruleaza({ casa -> operatie(casa()) }) { r ->
            asteptare.dismiss()
            r.onSuccess(gata)
            r.onFailure { arata(eroare(it), eroare = true) }
        }
    }

    /** Comenzile 90 (diagnostic), 74 (stare), 62 (ceas) și 76 (starea bonului): nimic fiscal. */
    private fun testConexiune() = cuCasa("Se testează legătura…", { casa ->
        val info = casa.diagnostic()
        val stare = casa.stare()
        val ceas = try { casa.dataOra() } catch (_: Exception) { "necitit" }
        val bon = try { casa.stareTranzactie() } catch (_: Exception) { null }
        buildString {
            append("Legătura funcționează.\n")
            append("Aparat: ").append(info.nume.ifBlank { "?" }).append('\n')
            append("Firmware: ").append(info.firmware.ifBlank { "?" }).append('\n')
            append("Serie: ").append(info.serie.ifBlank { "?" }).append("  ·  Memorie fiscală: ").append(info.memorieFiscala.ifBlank { "?" }).append('\n')
            append("Ceasul aparatului: ").append(ceas).append('\n')
            append("Stare: ").append(stare.rezumat).append('\n')
            append("Octeți de stare: ").append(ro.gelateriadamichele.casa.datecs.Cadru.inHex(stare.octeti)).append('\n')
            if (bon != null) append("Ultimul bon: nr. ").append(bon.numar).append(if (bon.deschis) " (DESCHIS, " else " (închis, ").append(Bani.afiseaza(bon.sumaBani)).append(")\n")
            append("Dialect: ").append(casa.dialect.nume)
        }
    }) { arata(it) }

    private fun bonDeProba() = cuCasa("Se tipărește bonul nefiscal de probă…", { casa ->
        casa.bonNefiscal(
            listOf(
                "PROBA DE TIPARIRE",
                "Gelateria da Michele",
                App.setari(this).locatieNume,
                SimpleDateFormat("dd.MM.yyyy HH:mm", Locale.US).format(Date()),
                "Acesta NU este bon fiscal.",
            ).filter { it.isNotBlank() },
        )
    }) { arata("Bonul nefiscal de probă a fost trimis la tipărit. Verificați hârtia: textul trebuie să fie întreg și lizibil.") }

    private fun anuleazaBon() {
        Ui.mesaj(this, "Anulați bonul deschis?", "Se trimite comanda de anulare a bonului fiscal rămas deschis pe casa de marcat.",
            butonPrincipal = "Anulează bonul", butonSecundar = "Renunță", culoare = Ui.ROSU) {
            cuCasa("Se anulează bonul…", { it.anuleazaBon() }) { arata("Bonul deschis a fost anulat.") }
        }
    }

    private fun arataJurnal() {
        val format = SimpleDateFormat("HH:mm:ss.SSS", Locale.US)
        val text = Imprimanta.jurnal.continut().joinToString("\n") { format.format(Date(it.moment)) + "  " + it.directie + "  " + it.text }
            .ifBlank { "Jurnalul este gol. Rulați întâi „Test conexiune”." }
        val v = Ui.text(this, text, 12f, Ui.CERNEALA).apply {
            typeface = Typeface.MONOSPACE
            setTextIsSelectable(true)
            setPadding(Ui.dp(this@SetariActivity, 16), Ui.dp(this@SetariActivity, 12), Ui.dp(this@SetariActivity, 16), Ui.dp(this@SetariActivity, 12))
        }
        AlertDialog.Builder(this)
            .setTitle("Ultimele cadre schimbate cu aparatul (fără parole)")
            .setView(ScrollView(this).apply { addView(v) })
            .setPositiveButton("Închide", null)
            .setNeutralButton("Golește") { _, _ -> Imprimanta.jurnal.goleste() }
            .show()
    }

    private fun salveazaOperator() {
        val tva = Setari.perechi(campTva.text.toString())
        val plati = Setari.perechi(campPlati.text.toString())
        if (tva == null || plati == null) {
            Toast.makeText(this, "Codurile se scriu sub forma A=1 B=2, respectiv numerar=0 card=1", Toast.LENGTH_LONG).show(); return
        }
        val cfg = ConfigOperator(
            codOperator = campOperator.text.toString().trim(),
            parolaOperator = campParola.text.toString().trim(),
            numarCasa = campCasa.text.toString().trim(),
            grupeTva = tva,
            coduriPlata = plati,
        )
        val s = App.setari(this)
        s.configOperator = cfg
        campTimeout.text.toString().toLongOrNull()?.let { s.timeoutMs = it }
        Imprimanta.deconecteaza()
        val lipsa = DialectX().verificaConfig(cfg)
        Ui.mesaj(this, "Datele operatorului au fost salvate", lipsa ?: "Verificați-le cu un bon nefiscal de probă, apoi cu primul bon fiscal, împreună cu tehnicianul de service.")
    }

    // ---------------------------------------------------------------- server

    private fun arataNetrimise() {
        val elemente = App.bazaDate(this).netrimise()
        val format = SimpleDateFormat("dd.MM HH:mm", Locale.US)
        val text = elemente.joinToString("\n\n") { e ->
            val ce = if (e.tip == "raport_z") "Raport Z" else "Vânzare"
            val detalii = try {
                val j = org.json.JSONObject(e.payload)
                if (e.tip == "raport_z") "nr. ${j.opt("numar_z")}, ${Bani.afiseaza(j.optLong("total_bani"))}"
                else "bon ${j.opt("numar_bon")}, ${Bani.afiseaza(j.optLong("total_bani"))}"
            } catch (_: Exception) { "" }
            "$ce din ${format.format(Date(e.creatLa))} — $detalii\n" +
                (if (e.respins) "NECESITĂ VERIFICARE: " else if (e.incercari > 0) "încercări: ${e.incercari}; " else "") + (e.ultimaEroare ?: "în așteptare") +
                "\nuuid: ${e.uuid}"
        }.ifBlank { "Totul a fost trimis la server." }
        Ui.mesaj(this, "De trimis la server (${elemente.size})", text, butonPrincipal = "Închide")
    }

    /** Citește ultimul Raport Z din memoria fiscală (comanda 64) și îl pune în coada către server. */
    private fun retrimiteUltimulZ() = cuCasa("Se citește ultimul Raport Z…", { casa -> casa.ultimulRaportZ() }) { z ->
        if (z == null) {
            arata("Casa de marcat nu a întors datele ultimului Raport Z.", eroare = true)
        } else {
            val azi = SimpleDateFormat("yyyy-MM-dd", Locale.US).format(Date())
            Ui.mesaj(
                this, "Raportul Z nr. ${z.numar}",
                "Total: ${Bani.afiseaza(z.totalBani)}.\n\nSe trimite la server cu data de azi ($azi) și fără numărul de bonuri și încasările pe moduri de plată " +
                    "(nu se mai pot citi după închiderea zilei). Dacă serverul îl are deja, nu se schimbă nimic.",
                butonPrincipal = "Trimite", butonSecundar = "Renunță",
            ) {
                val adaugat = App.bazaDate(this).adaugaRaportZ(z.numar, Contract.raportZ(z, azi, 0))
                Sincronizare.acum()
                arata(if (adaugat) "Raportul Z nr. ${z.numar} a fost pus în coada de trimitere." else "Raportul Z nr. ${z.numar} era deja în coada acestei tablete.")
                arataStareServer()
            }
        }
    }

    private fun schimbaCodul() {
        Ui.cereCod(this, "Cod de service nou", "Introduceți 4–6 cifre.") { cod ->
            if (!Regex("""\d{4,6}""").matches(cod)) {
                Toast.makeText(this, "Codul trebuie să aibă între 4 și 6 cifre", Toast.LENGTH_LONG).show()
            } else {
                Ui.cereCod(this, "Repetați codul", "Introduceți încă o dată același cod.") { repetat ->
                    if (repetat == cod) {
                        App.setari(this).seteazaCodService(cod)
                        Toast.makeText(this, "Codul de service a fost schimbat", Toast.LENGTH_LONG).show()
                    } else {
                        Toast.makeText(this, "Codurile nu se potrivesc", Toast.LENGTH_LONG).show()
                    }
                }
            }
        }
    }
}
