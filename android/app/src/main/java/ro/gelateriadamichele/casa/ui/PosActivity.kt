package ro.gelateriadamichele.casa.ui

import android.Manifest
import android.app.Activity
import android.app.AlertDialog
import android.content.Intent
import android.graphics.Color
import android.graphics.Typeface
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.text.InputType
import android.text.TextUtils
import android.view.Gravity
import android.view.View
import android.view.WindowManager
import android.widget.GridLayout
import android.widget.HorizontalScrollView
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import android.widget.Toast
import ro.gelateriadamichele.casa.Actualizare
import ro.gelateriadamichele.casa.App
import ro.gelateriadamichele.casa.Chiosc
import ro.gelateriadamichele.casa.ExceptieConectare
import ro.gelateriadamichele.casa.Imprimanta
import ro.gelateriadamichele.casa.Sincronizare
import ro.gelateriadamichele.casa.datecs.CasaDeMarcat
import ro.gelateriadamichele.casa.datecs.EmitereBon
import ro.gelateriadamichele.casa.datecs.ExceptieLegatura
import ro.gelateriadamichele.casa.datecs.RezultatBon
import ro.gelateriadamichele.casa.datecs.RezultatRaport
import ro.gelateriadamichele.casa.datecs.RezultatRecuperare
import ro.gelateriadamichele.casa.datecs.TipRaport
import ro.gelateriadamichele.casa.nucleu.Bani
import ro.gelateriadamichele.casa.nucleu.Catalog
import ro.gelateriadamichele.casa.nucleu.CerereBon
import ro.gelateriadamichele.casa.nucleu.Cos
import ro.gelateriadamichele.casa.nucleu.LinieBon
import ro.gelateriadamichele.casa.nucleu.PlataBon
import ro.gelateriadamichele.casa.nucleu.Produs
import ro.gelateriadamichele.casa.server.Contract
import ro.gelateriadamichele.casa.server.LogicaActualizare
import ro.gelateriadamichele.casa.ui.Ui.margini
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.UUID

/** Ecranul de vânzare: produse în stânga, bonul curent în dreapta. */
class PosActivity : Activity() {
    private val cos = Cos()
    private var catalog: Catalog? = null
    private var categorie: String? = null
    private var ocupat = false
    private var dialogRecuperare: AlertDialog? = null

    private lateinit var titlu: TextView
    private lateinit var cipImprimanta: TextView
    private lateinit var cipCoada: TextView
    private lateinit var banda: TextView
    private lateinit var randCategorii: LinearLayout
    private lateinit var grila: GridLayout
    private lateinit var mesajGol: TextView
    private lateinit var listaCos: LinearLayout
    private lateinit var total: TextView
    private lateinit var numarArticole: TextView
    private lateinit var butonNumerar: TextView
    private lateinit var butonCard: TextView
    private lateinit var butonMixt: TextView
    private lateinit var butonGoleste: TextView

    private val principal = Handler(Looper.getMainLooper())
    private val laSchimbare: () -> Unit = { actualizeazaAntet(); incarcaCatalogDacaSAschimbat(); urmaresteActualizarea() }
    private val verificaPeriodic = object : Runnable {
        override fun run() {
            if (!ocupat && App.setari(this@PosActivity).imprimantaMac.isNotEmpty()) Imprimanta.verifica()
            urmaresteActualizarea()
            principal.postDelayed(this, 45_000)
        }
    }

    // --- actualizarea automată ---
    private var inFata = false
    private var ultimaAtingere = System.currentTimeMillis()
    private var ferestreDeschise = 0
    private var dialogActualizare: AlertDialog? = null

    override fun onUserInteraction() {
        super.onUserInteraction()
        ultimaAtingere = System.currentTimeMillis()
    }

    /**
     * Instalează versiunea nouă (deja descărcată și verificată) doar când casa este în repaus:
     * coș gol, niciun bon în lucru, nicio operațiune, nicio fereastră deschisă și ecran neatins
     * de un minut. Instalarea repornește aplicația.
     */
    private fun urmaresteActualizarea() {
        when (Actualizare.stare) {
            Actualizare.Stare.PREGATITA -> {
                val repaus = (System.currentTimeMillis() - ultimaAtingere) / 1000
                val poate = dialogActualizare == null && LogicaActualizare.poateInstalaAcum(
                    peEcranulDeVanzare = inFata && ferestreDeschise == 0 && dialogRecuperare?.isShowing != true,
                    cosGol = cos.esteGol,
                    bonInLucru = App.bazaDate(this).citeste() != null,
                    operatiuneInCurs = ocupat,
                    secundeDeLaUltimaAtingere = repaus,
                )
                if (poate) {
                    ocupat = true
                    dialogActualizare = Ui.asteptare(this, "Se actualizează aplicația…")
                    // Instalarea se pregătește pe firul casei de marcat, ca să nu se suprapună cu nimic.
                    Imprimanta.ruleaza({ _ -> Actualizare.instaleazaDacaEstePregatita(applicationContext) }) { r ->
                        if (r.getOrNull() != true) inchideActualizarea()
                    }
                }
            }
            Actualizare.Stare.SE_INSTALEAZA -> {}
            else -> if (dialogActualizare != null) inchideActualizarea()
        }
    }

    private fun inchideActualizarea() {
        dialogActualizare?.let { if (it.isShowing && !isDestroyed) it.dismiss() }
        if (dialogActualizare != null) ocupat = false
        dialogActualizare = null
        actualizeazaAntet()
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
        setContentView(construieste())
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S && !Imprimanta.arePermisiune(this)) {
            requestPermissions(arrayOf(Manifest.permission.BLUETOOTH_CONNECT), 1)
        }
    }

    override fun onResume() {
        super.onResume()
        val setari = App.setari(this)
        if (setari.revocat) {
            startActivity(Intent(this, RevocatActivity::class.java)); return
        }
        if (!setari.esteActivat && !setari.reactivareNecesara) {
            startActivity(Intent(this, ActivareActivity::class.java)); return
        }
        Chiosc.aplicaPolitici(this)
        Chiosc.blocheaza(this)
        inFata = true
        ultimaAtingere = System.currentTimeMillis()
        Imprimanta.asculta(laSchimbare)
        Sincronizare.asculta(laSchimbare)
        incarcaCatalog()
        actualizeazaAntet()
        principal.removeCallbacks(verificaPeriodic)
        principal.postDelayed(verificaPeriodic, 1_000)
        if (!setari.areCodService) cereCodServiceNou()
        else if (App.bazaDate(this).citeste() != null && !ocupat) lamuresteBonul(automat = true)
    }

    override fun onPause() {
        super.onPause()
        inFata = false
        Imprimanta.nuMaiAsculta(laSchimbare)
        Sincronizare.nuMaiAsculta(laSchimbare)
        principal.removeCallbacks(verificaPeriodic)
    }

    @Deprecated("Butonul Înapoi nu face nimic pe ecranul de vânzare")
    override fun onBackPressed() {
        // Ecranul de vânzare este ecranul principal al tabletei: nu se iese din el.
    }

    // ------------------------------------------------------------------ construcția ecranului

    private fun construieste(): View {
        val c = this
        val radacina = Ui.vertical(c).apply { setBackgroundColor(Ui.ALB_CALD) }

        // Antet
        val antet = Ui.orizontal(c).apply {
            setBackgroundColor(Ui.BLEUMARIN)
            setPadding(Ui.dp(c, 24), Ui.dp(c, 10), Ui.dp(c, 16), Ui.dp(c, 10))
        }
        val nume = Ui.vertical(c)
        nume.addView(Ui.text(c, "GELATERIA DA MICHELE", 12f, Ui.AURIU, gros = true).apply { letterSpacing = 0.18f })
        titlu = Ui.text(c, "", 20f, Ui.ALB, gros = true).apply { maxLines = 1; ellipsize = TextUtils.TruncateAt.END }
        nume.addView(titlu)
        antet.addView(nume, Ui.lp(0, Ui.WRAP, 1f))
        cipImprimanta = cip("") { verificaImprimantaLaCerere() }
        cipCoada = cip("") {
            Toast.makeText(c, "Se trimite la server…", Toast.LENGTH_SHORT).show()
            Sincronizare.acum(fortat = true)
        }
        antet.addView(cipImprimanta, Ui.lp(Ui.WRAP, Ui.WRAP).margini(c, dreapta = 10))
        antet.addView(cipCoada, Ui.lp(Ui.WRAP, Ui.WRAP).margini(c, dreapta = 10))
        antet.addView(
            Ui.buton(c, "Rapoarte", Ui.BLEUMARIN_DESCHIS, Ui.ALB, 16f) { rapoarte() }.apply { minHeight = Ui.dp(c, 48) },
            Ui.lp(Ui.WRAP, Ui.WRAP).margini(c, dreapta = 10),
        )
        antet.addView(
            Ui.buton(c, "⚙", Ui.BLEUMARIN_DESCHIS, Ui.AURIU, 22f) { deschideSetari() }.apply {
                minHeight = Ui.dp(c, 48); contentDescription = "Setări"
                setPadding(Ui.dp(c, 16), Ui.dp(c, 6), Ui.dp(c, 16), Ui.dp(c, 6))
            },
            Ui.lp(Ui.WRAP, Ui.WRAP),
        )
        radacina.addView(antet)

        banda = Ui.text(c, "", 14f, Ui.BLEUMARIN, gros = true).apply {
            setBackgroundColor(Ui.AURIU_PAL)
            gravity = Gravity.CENTER
            setPadding(Ui.dp(c, 12), Ui.dp(c, 6), Ui.dp(c, 12), Ui.dp(c, 6))
            visibility = View.GONE
        }
        radacina.addView(banda)

        val corp = Ui.orizontal(c).apply { gravity = Gravity.TOP }

        // Stânga: categorii + produse
        val stanga = Ui.vertical(c).apply { setPadding(Ui.dp(c, 20), Ui.dp(c, 14), Ui.dp(c, 10), 0) }
        randCategorii = Ui.orizontal(c)
        stanga.addView(HorizontalScrollView(c).apply { isHorizontalScrollBarEnabled = false; addView(randCategorii) })
        grila = GridLayout(c)
        mesajGol = Ui.text(c, "", 18f, Ui.GRI).apply { gravity = Gravity.CENTER; setPadding(0, Ui.dp(c, 80), 0, 0) }
        val zona = Ui.vertical(c)
        zona.addView(grila)
        zona.addView(mesajGol)
        stanga.addView(ScrollView(c).apply { addView(zona); isVerticalScrollBarEnabled = false }, Ui.lp(Ui.MATCH, 0, 1f).margini(c, sus = 12))
        corp.addView(stanga, Ui.lp(0, Ui.MATCH, 1.75f))

        // Dreapta: bonul curent
        val bon = Ui.card(c).apply { setPadding(0, 0, 0, 0) }
        val capBon = Ui.orizontal(c).apply { setPadding(Ui.dp(c, 20), Ui.dp(c, 16), Ui.dp(c, 12), Ui.dp(c, 8)) }
        capBon.addView(Ui.text(c, "Bon curent", 20f, Ui.BLEUMARIN, gros = true), Ui.lp(0, Ui.WRAP, 1f))
        butonGoleste = Ui.text(c, "Golește", 15f, Ui.ROSU, gros = true).apply {
            setPadding(Ui.dp(c, 12), Ui.dp(c, 10), Ui.dp(c, 12), Ui.dp(c, 10))
            setOnClickListener { golesteCuConfirmare() }
        }
        capBon.addView(butonGoleste)
        bon.addView(capBon)
        listaCos = Ui.vertical(c)
        bon.addView(ScrollView(c).apply { addView(listaCos) }, Ui.lp(Ui.MATCH, 0, 1f))
        val subsol = Ui.vertical(c).apply {
            setPadding(Ui.dp(c, 20), Ui.dp(c, 12), Ui.dp(c, 20), Ui.dp(c, 18))
            background = Ui.fond(Ui.ALB_CALD, 0, c)
        }
        val randTotal = Ui.orizontal(c)
        val stangaTotal = Ui.vertical(c)
        stangaTotal.addView(Ui.text(c, "TOTAL", 13f, Ui.GRI, gros = true).apply { letterSpacing = 0.12f })
        numarArticole = Ui.text(c, "", 14f, Ui.GRI)
        stangaTotal.addView(numarArticole)
        randTotal.addView(stangaTotal, Ui.lp(0, Ui.WRAP, 1f))
        total = Ui.text(c, "", 38f, Ui.BLEUMARIN, gros = true)
        randTotal.addView(total)
        subsol.addView(randTotal)
        val plati = Ui.orizontal(c)
        butonNumerar = Ui.buton(c, "Numerar", Ui.BLEUMARIN, Ui.ALB, 22f) { plateste("numerar") }.apply { minHeight = Ui.dp(c, 76) }
        butonCard = Ui.buton(c, "Card", Ui.AURIU, Ui.BLEUMARIN, 22f) { plateste("card") }.apply { minHeight = Ui.dp(c, 76) }
        plati.addView(butonNumerar, Ui.lp(0, Ui.WRAP, 1f).margini(c, dreapta = 6))
        plati.addView(butonCard, Ui.lp(0, Ui.WRAP, 1f).margini(c, stanga = 6))
        subsol.addView(plati, Ui.lp().margini(c, sus = 12))
        butonMixt = Ui.buton(c, "Plată mixtă: o parte card, restul numerar", Ui.ALB, Ui.BLEUMARIN, 15f, contur = Ui.LINIE) { platesteMixt() }
            .apply { minHeight = Ui.dp(c, 48) }
        subsol.addView(butonMixt, Ui.lp().margini(c, sus = 10))
        bon.addView(View(c).apply { setBackgroundColor(Ui.LINIE) }, Ui.lp(Ui.MATCH, Ui.dp(c, 1)))
        bon.addView(subsol)
        bon.clipToOutline = true
        corp.addView(bon, Ui.lp(0, Ui.MATCH, 1f).margini(c, stanga = 10, sus = 14, dreapta = 20, jos = 16))

        radacina.addView(corp, Ui.lp(Ui.MATCH, 0, 1f))
        return radacina
    }

    private fun cip(text: String, actiune: () -> Unit): TextView = Ui.text(this, text, 14f, Ui.ALB, gros = true).apply {
        setPadding(Ui.dp(this@PosActivity, 14), Ui.dp(this@PosActivity, 10), Ui.dp(this@PosActivity, 14), Ui.dp(this@PosActivity, 10))
        background = Ui.fond(Ui.BLEUMARIN_DESCHIS, 20, this@PosActivity)
        maxLines = 1
        setOnClickListener { actiune() }
    }

    // ------------------------------------------------------------------ antet și stare

    private fun actualizeazaAntet() {
        val setari = App.setari(this)
        val locatie = catalog?.locatie?.ifBlank { null } ?: setari.locatieNume
        val casa = catalog?.casa?.ifBlank { null } ?: setari.casaNume
        titlu.text = listOf(locatie, casa).filter { it.isNotBlank() }.joinToString("  ·  ").ifBlank { "Casa de marcat" }

        val (punct, eticheta) = when (Imprimanta.stare) {
            Imprimanta.Stare.CONECTATA -> {
                val s = Imprimanta.ultimaStare
                when {
                    s != null && s.blocante.isNotEmpty() -> Ui.ROSU to "Casa: " + scurt(s.blocante.first())
                    s != null && s.hartiePeTerminate -> Ui.AURIU to "Casa: hârtie pe terminate"
                    else -> Color.parseColor("#4ADE80") to "Casa de marcat conectată"
                }
            }
            Imprimanta.Stare.NECONFIGURATA -> Ui.AURIU to "Casa de marcat nealeasă"
            Imprimanta.Stare.DECONECTATA -> Ui.GRI to "Casa de marcat deconectată"
            Imprimanta.Stare.EROARE -> Ui.ROSU to "Casa de marcat: " + Imprimanta.mesaj.lowercase()
        }
        cipImprimanta.text = "●  $eticheta"
        cipImprimanta.setTextColor(if (punct == Ui.GRI) Color.parseColor("#C9CED6") else Ui.ALB)
        cipImprimanta.background = Ui.fond(if (punct == Ui.ROSU) Ui.ROSU else Ui.BLEUMARIN_DESCHIS, 20, this, if (punct == Ui.ROSU) null else punct)

        val n = App.bazaDate(this).numarNetrimise()
        cipCoada.text = when (n) {
            0 -> "✓  Totul trimis"
            1 -> "↑  O vânzare de trimis"
            else -> "↑  $n vânzări de trimis"
        }
        cipCoada.background = Ui.fond(Ui.BLEUMARIN_DESCHIS, 20, this, if (n > 0) Ui.AURIU else null)

        val mesaje = ArrayList<String>()
        if (!Chiosc.esteProprietar(this)) mesaje.add("Mod chioșc inactiv")
        when (Actualizare.stare) {
            Actualizare.Stare.SE_INSTALEAZA -> mesaje.add("Se actualizează aplicația…")
            Actualizare.Stare.PREGATITA -> mesaje.add("Actualizare pregătită: se instalează când casa este în repaus")
            Actualizare.Stare.DISPONIBILA -> mesaje.add("Versiune nouă disponibilă (${Actualizare.versiuneNoua})")
            else -> {}
        }
        if (setari.reactivareNecesara) mesaje.add("Serverul nu mai recunoaște tableta — este nevoie de un cod nou de activare (Setări)")
        banda.text = mesaje.joinToString("   ·   ")
        banda.visibility = if (mesaje.isEmpty()) View.GONE else View.VISIBLE
    }

    private fun scurt(mesaj: String): String = mesaj.substringBefore('.').lowercase().removePrefix("casa de marcat ").take(40)

    private fun verificaImprimantaLaCerere() {
        if (ocupat) return
        Toast.makeText(this, "Se verifică legătura cu casa de marcat…", Toast.LENGTH_SHORT).show()
        Imprimanta.ruleaza({ casa -> casa().stare() }) { r ->
            r.onSuccess { Toast.makeText(this, "Casa de marcat: " + it.rezumat, Toast.LENGTH_LONG).show() }
            r.onFailure { Ui.mesaj(this, "Casa de marcat nu răspunde", EmitereBon.mesajPentru(it).let { m -> if (it is ExceptieConectare) it.message ?: m else m }, EmitereBon.detaliu(it), Ui.ROSU) }
            actualizeazaAntet()
        }
    }

    // ------------------------------------------------------------------ catalog și produse

    private var versiuneAfisata: String? = null

    private fun incarcaCatalogDacaSAschimbat() {
        val nou = App.setari(this).citesteCatalog() ?: return
        if (nou.versiune != versiuneAfisata) incarcaCatalog()
    }

    private fun incarcaCatalog() {
        catalog = App.setari(this).citesteCatalog()
        versiuneAfisata = catalog?.versiune
        val categorii = catalog?.categorii.orEmpty()
        if (categorie != null && categorie !in categorii) categorie = null
        deseneazaCategorii(categorii)
        deseneazaProduse()
        deseneazaCos()
    }

    private fun deseneazaCategorii(categorii: List<String>) {
        randCategorii.removeAllViews()
        if (categorii.size < 2) return
        for (nume in listOf<String?>(null) + categorii) {
            val ales = nume == categorie
            val v = Ui.text(this, nume ?: "Toate", 17f, if (ales) Ui.ALB else Ui.BLEUMARIN, gros = true).apply {
                gravity = Gravity.CENTER
                minHeight = Ui.dp(this@PosActivity, 52)
                setPadding(Ui.dp(this@PosActivity, 22), 0, Ui.dp(this@PosActivity, 22), 0)
                background = Ui.apasabil(if (ales) Ui.BLEUMARIN else Ui.ALB, 26, this@PosActivity, if (ales) null else Ui.LINIE)
                setOnClickListener { categorie = nume; deseneazaCategorii(categorii); deseneazaProduse() }
            }
            randCategorii.addView(v, Ui.lp(Ui.WRAP, Ui.WRAP).margini(this, dreapta = 10))
        }
    }

    private fun deseneazaProduse() {
        grila.removeAllViews()
        val produse = catalog?.produse.orEmpty().filter { categorie == null || it.categorie == categorie }
        mesajGol.visibility = if (produse.isEmpty()) View.VISIBLE else View.GONE
        mesajGol.text = if (catalog == null) {
            "Catalogul de produse nu a fost încă descărcat.\nVerificați legătura la internet; se reîncearcă automat."
        } else {
            "Nu există produse de vândut la această casă.\nAdăugați-le din panoul de administrare."
        }
        val latime = resources.displayMetrics.widthPixels * 1.75f / 2.75f - Ui.dp(this, 30)
        val coloane = (latime / Ui.dp(this, 178)).toInt().coerceIn(2, 7)
        grila.columnCount = coloane
        for (p in produse) {
            val lp = GridLayout.LayoutParams(GridLayout.spec(GridLayout.UNDEFINED), GridLayout.spec(GridLayout.UNDEFINED, 1f)).apply {
                width = 0
                height = Ui.dp(this@PosActivity, 124)
                setMargins(0, 0, Ui.dp(this@PosActivity, 12), Ui.dp(this@PosActivity, 12))
            }
            grila.addView(placuta(p), lp)
        }
        // Completează ultimul rând, ca plăcuțele să aibă aceeași lățime.
        val rest = (coloane - produse.size % coloane) % coloane
        repeat(if (produse.isEmpty()) 0 else rest) {
            grila.addView(View(this), GridLayout.LayoutParams(GridLayout.spec(GridLayout.UNDEFINED), GridLayout.spec(GridLayout.UNDEFINED, 1f)).apply { width = 0; height = 1 })
        }
    }

    private fun placuta(p: Produs): View {
        val fond = try { if (p.culoare != null) Color.parseColor(p.culoare) else Ui.ALB } catch (_: Exception) { Ui.ALB }
        val deschisa = Ui.esteDeschisa(fond)
        val culoareText = if (deschisa) Ui.BLEUMARIN else Ui.ALB
        val v = Ui.vertical(this).apply {
            background = Ui.apasabil(fond, 16, this@PosActivity, if (fond == Ui.ALB) Ui.LINIE else null)
            elevation = Ui.dp(this@PosActivity, 1).toFloat()
            setPadding(Ui.dp(this@PosActivity, 14), Ui.dp(this@PosActivity, 12), Ui.dp(this@PosActivity, 14), Ui.dp(this@PosActivity, 12))
            isClickable = true
            setOnClickListener { cos.adauga(p); deseneazaCos() }
        }
        v.addView(Ui.text(this, p.nume, 18f, culoareText, gros = true).apply { maxLines = 3; ellipsize = TextUtils.TruncateAt.END; setLineSpacing(0f, 1.05f) }, Ui.lp(Ui.MATCH, 0, 1f))
        v.addView(Ui.text(this, Bani.afiseaza(p.pretBani), 16f, culoareText).apply { alpha = if (deschisa) 0.75f else 0.9f })
        return v
    }

    // ------------------------------------------------------------------ coșul

    private fun deseneazaCos() {
        val c = this
        listaCos.removeAllViews()
        if (cos.esteGol) {
            listaCos.addView(
                Ui.text(c, "Atingeți un produs\npentru a începe un bon.", 17f, Ui.GRI).apply { gravity = Gravity.CENTER; setPadding(0, Ui.dp(c, 70), 0, 0) },
            )
        }
        for (l in cos.continut) listaCos.addView(randCos(l))
        total.text = Bani.afiseaza(cos.totalBani)
        val n = cos.numarArticole
        numarArticole.text = when (n) { 0L -> "niciun produs"; 1L -> "un produs"; else -> "$n produse" }
        val plati = catalog?.plati?.map { it.cod } ?: listOf("numerar", "card")
        Ui.activeaza(butonNumerar, !cos.esteGol && "numerar" in plati)
        Ui.activeaza(butonCard, !cos.esteGol && "card" in plati)
        Ui.activeaza(butonMixt, !cos.esteGol && "card" in plati && "numerar" in plati && cos.totalBani >= 2)
        butonGoleste.visibility = if (cos.esteGol) View.INVISIBLE else View.VISIBLE
    }

    private fun randCos(l: LinieBon): View {
        val c = this
        val rand = Ui.orizontal(c).apply { setPadding(Ui.dp(c, 20), Ui.dp(c, 8), Ui.dp(c, 8), Ui.dp(c, 8)) }
        val nume = Ui.vertical(c)
        nume.addView(Ui.text(c, l.nume, 17f, Ui.CERNEALA, gros = true).apply { maxLines = 2; ellipsize = TextUtils.TruncateAt.END })
        nume.addView(Ui.text(c, Bani.afiseaza(l.pretUnitarBani) + " / buc.", 13f, Ui.GRI))
        rand.addView(nume, Ui.lp(0, Ui.WRAP, 1f))
        fun rotund(semn: String, descriere: String, actiune: () -> Unit) = Ui.text(c, semn, 24f, Ui.BLEUMARIN, gros = true).apply {
            gravity = Gravity.CENTER
            contentDescription = descriere
            background = Ui.apasabil(Ui.ALB_CALD, 24, c, Ui.LINIE)
            setOnClickListener { actiune(); deseneazaCos() }
        }
        rand.addView(rotund("−", "Scade") { cos.minus(l.plu) }, Ui.lp(Ui.dp(c, 48), Ui.dp(c, 48)))
        rand.addView(Ui.text(c, Bani.afiseazaCantitate(l.cantitateMiimi), 20f, Ui.BLEUMARIN, gros = true).apply { gravity = Gravity.CENTER }, Ui.lp(Ui.dp(c, 44), Ui.WRAP))
        rand.addView(rotund("+", "Adaugă") { cos.plus(l.plu) }, Ui.lp(Ui.dp(c, 48), Ui.dp(c, 48)))
        rand.addView(Ui.text(c, Bani.formatPret(l.valoareBani).replace('.', ','), 18f, Ui.CERNEALA, gros = true).apply { gravity = Gravity.END }, Ui.lp(Ui.dp(c, 86), Ui.WRAP))
        rand.addView(
            Ui.text(c, "✕", 18f, Ui.GRI).apply {
                gravity = Gravity.CENTER; contentDescription = "Șterge linia"
                setOnClickListener { cos.sterge(l.plu); deseneazaCos() }
            },
            Ui.lp(Ui.dp(c, 48), Ui.dp(c, 48)),
        )
        return rand
    }

    private fun golesteCuConfirmare() {
        if (cos.esteGol) return
        Ui.mesaj(this, "Goliți bonul curent?", "Toate produsele de pe bon vor fi șterse. Nu s-a emis nimic pe casa de marcat.",
            butonPrincipal = "Golește", culoare = Ui.ROSU, butonSecundar = "Păstrează") { cos.goleste(); deseneazaCos() }
    }

    // ------------------------------------------------------------------ plata

    private fun plateste(cod: String) {
        if (ocupat || cos.esteGol) return
        if (App.bazaDate(this).citeste() != null) { lamuresteBonul(automat = false); return }
        val totalBani = cos.totalBani
        if (cod == "card") {
            Ui.mesaj(
                this, "Plată cu cardul — " + Bani.afiseaza(totalBani),
                "Încasați întâi suma pe terminalul bancar. După ce plata a fost aprobată, emiteți bonul fiscal.",
                butonPrincipal = "Emite bonul", butonSecundar = "Înapoi",
            ) { emite(listOf(PlataBon("card", totalBani))) }
        } else {
            dialogNumerar(totalBani)
        }
    }

    /** Plată mixtă: întâi suma de pe card (încasată pe terminalul bancar), restul în numerar. */
    private fun platesteMixt() {
        if (ocupat || cos.esteGol) return
        if (App.bazaDate(this).citeste() != null) { lamuresteBonul(automat = false); return }
        val totalBani = cos.totalBani
        Ui.cereSuma(
            this, "Plată mixtă — total " + Bani.afiseaza(totalBani),
            "Scrieți suma care se plătește CU CARDUL. Restul se plătește în numerar.",
            "Continuă",
            verifica = { s ->
                when {
                    s == null -> "Scrieți suma de pe card" to false
                    s <= 0 -> "Suma de pe card trebuie să fie mai mare decât zero" to false
                    s >= totalBani -> "Suma de pe card trebuie să fie mai mică decât totalul" to false
                    else -> ("Rămâne în numerar: " + Bani.afiseaza(totalBani - s)) to true
                }
            },
        ) { cardBani ->
            if (cos.totalBani != totalBani) return@cereSuma
            Ui.mesaj(
                this, "Card — " + Bani.afiseaza(cardBani),
                "Încasați întâi " + Bani.afiseaza(cardBani) + " pe terminalul bancar. După ce plata a fost aprobată, continuați cu numerarul (" +
                    Bani.afiseaza(totalBani - cardBani) + ").\n\nDacă plata cu cardul NU a fost aprobată, apăsați „Înapoi”: nu s-a emis nimic.",
                butonPrincipal = "Cardul a fost aprobat", butonSecundar = "Înapoi",
            ) { dialogNumerar(totalBani, cardBani) }
        }
    }

    /** Numerar: opțional suma primită de la client, cu afișarea restului. */
    private fun dialogNumerar(totalBon: Long, cardBani: Long = 0) {
        val c = this
        // La plata mixtă, „totalul” acestui dialog este partea rămasă de plătit în numerar.
        val totalBani = totalBon - cardBani
        var tastat = ""
        val continut = Ui.vertical(c).apply { setPadding(Ui.dp(c, 28), Ui.dp(c, 22), Ui.dp(c, 28), Ui.dp(c, 22)) }
        val sus = Ui.orizontal(c)
        sus.addView(Ui.text(c, if (cardBani > 0) "Plată mixtă — numerar" else "Plată în numerar", 22f, Ui.BLEUMARIN, gros = true), Ui.lp(0, Ui.WRAP, 1f))
        sus.addView(Ui.text(c, (if (cardBani > 0) "Numerar  " else "Total  ") + Bani.afiseaza(totalBani), 22f, Ui.BLEUMARIN, gros = true))
        if (cardBani > 0) {
            continut.addView(Ui.text(c, "Total bon " + Bani.afiseaza(totalBon) + "  ·  card " + Bani.afiseaza(cardBani), 15f, Ui.GRI), Ui.lp().margini(c, sus = 4))
        }
        continut.addView(sus)

        val corp = Ui.orizontal(c).apply { gravity = Gravity.TOP }
        val stanga = Ui.vertical(c)
        stanga.addView(Ui.text(c, "SUMA PRIMITĂ (opțional)", 12f, Ui.GRI, gros = true).apply { letterSpacing = 0.1f })
        val primit = Ui.text(c, "", 34f, Ui.CERNEALA, gros = true).apply {
            background = Ui.fond(Ui.ALB_CALD, 12, c, Ui.LINIE)
            setPadding(Ui.dp(c, 16), Ui.dp(c, 10), Ui.dp(c, 16), Ui.dp(c, 10))
            gravity = Gravity.END
        }
        stanga.addView(primit, Ui.lp().margini(c, sus = 6))
        val rest = Ui.text(c, "", 24f, Ui.VERDE, gros = true)
        stanga.addView(rest, Ui.lp().margini(c, sus = 14))
        val rapide = Ui.orizontal(c)
        stanga.addView(rapide, Ui.lp().margini(c, sus = 14))
        corp.addView(stanga, Ui.lp(0, Ui.WRAP, 1f).margini(c, dreapta = 24))

        val taste = GridLayout(c).apply { columnCount = 3 }
        corp.addView(taste, Ui.lp(Ui.WRAP, Ui.WRAP))
        continut.addView(corp, Ui.lp().margini(c, sus = 18))

        val dialog = AlertDialog.Builder(c).setView(continut).create()
        val emite = Ui.buton(c, "Emite bonul", Ui.BLEUMARIN, Ui.ALB, 20f) {}
        fun sumaPrimita(): Long? = if (tastat.isEmpty()) totalBani else Bani.parseazaSuma(tastat)
        fun actualizeaza() {
            primit.text = if (tastat.isEmpty()) "exact" else tastat.replace('.', ',') + " lei"
            primit.setTextColor(if (tastat.isEmpty()) Ui.GRI else Ui.CERNEALA)
            val s = sumaPrimita()
            when {
                s == null -> { rest.text = "Sumă nevalidă"; rest.setTextColor(Ui.ROSU) }
                s < totalBani -> { rest.text = "Mai trebuie " + Bani.afiseaza(totalBani - s); rest.setTextColor(Ui.ROSU) }
                else -> { rest.text = "Rest de dat: " + Bani.afiseaza(s - totalBani); rest.setTextColor(Ui.VERDE) }
            }
            Ui.activeaza(emite, s != null && s >= totalBani)
        }
        for (bancnota in listOf(5000L, 10000L, 20000L, 50000L).filter { it > totalBani }.take(3)) {
            rapide.addView(
                Ui.buton(c, (bancnota / 100).toString() + " lei", Ui.AURIU_PAL, Ui.BLEUMARIN, 17f) { tastat = (bancnota / 100).toString(); actualizeaza() },
                Ui.lp(Ui.WRAP, Ui.WRAP).margini(c, dreapta = 8),
            )
        }
        for (tasta in listOf("1", "2", "3", "4", "5", "6", "7", "8", "9", ",", "0", "⌫")) {
            val b = Ui.buton(c, tasta, Ui.ALB, Ui.BLEUMARIN, 24f, contur = Ui.LINIE) {
                when (tasta) {
                    "⌫" -> tastat = tastat.dropLast(1)
                    "," -> if (!tastat.contains('.') && tastat.isNotEmpty()) tastat += "."
                    else -> if (tastat.length < 9 && (tastat.substringAfter('.', "").length < 2 || !tastat.contains('.'))) tastat += tasta
                }
                actualizeaza()
            }
            taste.addView(b, GridLayout.LayoutParams().apply {
                width = Ui.dp(c, 84); height = Ui.dp(c, 64)
                setMargins(Ui.dp(c, 4), Ui.dp(c, 4), Ui.dp(c, 4), Ui.dp(c, 4))
            })
        }
        val jos = Ui.orizontal(c).apply { gravity = Gravity.END }
        jos.addView(Ui.buton(c, "Înapoi", Ui.ALB, Ui.BLEUMARIN, 18f, contur = Ui.BLEUMARIN) { dialog.dismiss() }, Ui.lp(Ui.WRAP, Ui.WRAP).margini(c, dreapta = 12))
        emite.setOnClickListener {
            val s = sumaPrimita() ?: return@setOnClickListener
            if (s < totalBani) return@setOnClickListener
            dialog.dismiss()
            if (cos.totalBani != totalBon) return@setOnClickListener
            // Cardul se trimite primul: restul de dat clientului vine de la plata în numerar.
            emite(listOfNotNull(if (cardBani > 0) PlataBon("card", cardBani) else null, PlataBon("numerar", totalBani, s)))
        }
        jos.addView(emite, Ui.lp(Ui.dp(c, 240), Ui.WRAP))
        continut.addView(jos, Ui.lp().margini(c, sus = 18))
        actualizeaza()
        dialog.window?.setBackgroundDrawable(Ui.fond(Ui.ALB, 22, c))
        dialog.show()
        dialog.window?.setLayout(minOf(Ui.dp(c, 760), resources.displayMetrics.widthPixels - Ui.dp(c, 40)), Ui.WRAP)
    }

    // ------------------------------------------------------------------ emiterea bonului

    private fun emite(plati: List<PlataBon>) {
        if (ocupat) return
        val cerere = CerereBon(UUID.randomUUID().toString(), cos.continut, plati)
        val asteptare = Ui.asteptare(this, "Se emite bonul fiscal…")
        ocupat = true
        val baza = App.bazaDate(this)
        Imprimanta.ruleaza({ casa -> EmitereBon(casa(), baza).emite(cerere) }) { r ->
            ocupat = false
            asteptare.dismiss()
            actualizeazaAntet()
            r.onSuccess { rezultat ->
                when (rezultat) {
                    is RezultatBon.Emis -> bonEmis(rezultat.numarBon, cerere.totalBani, rezultat.restClientBani, cerere.plati)
                    is RezultatBon.Esuat -> {
                        if (rezultat.bonDeschisDinainte) {
                            Ui.mesaj(this, "Bonul nu a fost emis", rezultat.mesaj, rezultat.detaliu, Ui.ROSU,
                                butonPrincipal = "Anulează bonul deschis", butonSecundar = "Închide") { anuleazaBonDeschis() }
                        } else {
                            Ui.mesaj(this, "Bonul nu a fost emis", rezultat.mesaj + "\n\nProdusele au rămas în coș.", rezultat.detaliu, Ui.ROSU)
                        }
                    }
                    is RezultatBon.Necunoscut -> Ui.mesaj(this, "Verificare necesară", rezultat.mesaj, rezultat.detaliu, Ui.ROSU,
                        butonPrincipal = "Verifică acum", anulabil = false) { lamuresteBonul(automat = false) }
                }
            }
            r.onFailure { e ->
                Ui.mesaj(this, "Bonul nu a fost emis",
                    (if (e is ExceptieConectare) e.message ?: "" else EmitereBon.mesajPentru(e)) + "\n\nNu s-a început niciun bon. Produsele au rămas în coș.",
                    EmitereBon.detaliu(e), Ui.ROSU)
            }
        }
    }

    private fun bonEmis(numar: Long, totalBani: Long, restBani: Long, plati: List<PlataBon> = emptyList()) {
        cos.goleste()
        deseneazaCos()
        actualizeazaAntet()
        Sincronizare.acum()
        val c = this
        val continut = Ui.vertical(c).apply { gravity = Gravity.CENTER_HORIZONTAL; setPadding(Ui.dp(c, 36), Ui.dp(c, 30), Ui.dp(c, 36), Ui.dp(c, 26)) }
        continut.addView(
            Ui.text(c, "✓", 44f, Ui.ALB, gros = true).apply { gravity = Gravity.CENTER; background = Ui.fond(Ui.VERDE, 44, c) },
            Ui.lp(Ui.dp(c, 88), Ui.dp(c, 88)),
        )
        continut.addView(Ui.text(c, "Bon fiscal emis", 26f, Ui.BLEUMARIN, gros = true), Ui.lp(Ui.WRAP, Ui.WRAP).margini(c, sus = 16))
        continut.addView(Ui.text(c, "Nr. $numar  ·  " + Bani.afiseaza(totalBani), 20f, Ui.CERNEALA), Ui.lp(Ui.WRAP, Ui.WRAP).margini(c, sus = 6))
        if (plati.size > 1) {
            continut.addView(
                Ui.text(c, plati.joinToString("  ·  ") { (if (it.cod == "card") "Card " else "Numerar ") + Bani.afiseaza(it.sumaBani) }, 17f, Ui.GRI),
                Ui.lp(Ui.WRAP, Ui.WRAP).margini(c, sus = 4),
            )
        }
        if (restBani > 0) {
            continut.addView(
                Ui.text(c, "Rest de dat clientului: " + Bani.afiseaza(restBani), 26f, Ui.BLEUMARIN, gros = true).apply {
                    background = Ui.fond(Ui.AURIU_PAL, 14, c); setPadding(Ui.dp(c, 22), Ui.dp(c, 12), Ui.dp(c, 22), Ui.dp(c, 12))
                },
                Ui.lp(Ui.WRAP, Ui.WRAP).margini(c, sus = 18),
            )
        }
        val dialog = AlertDialog.Builder(c).setView(continut).create()
        continut.addView(Ui.buton(c, "Bon nou", Ui.BLEUMARIN, Ui.ALB, 20f) { dialog.dismiss() }, Ui.lp(Ui.dp(c, 260), Ui.WRAP).margini(c, sus = 24))
        dialog.window?.setBackgroundDrawable(Ui.fond(Ui.ALB, 22, c))
        if (isFinishing || isDestroyed) return
        // Cât timp fereastra este pe ecran (poate arăta restul de dat), aplicația nu se actualizează.
        ferestreDeschise++
        dialog.setOnDismissListener { ferestreDeschise--; ultimaAtingere = System.currentTimeMillis() }
        dialog.show()
        dialog.window?.setLayout(Ui.dp(c, 520), Ui.WRAP)
        // Fără rest de dat, mesajul dispare singur.
        if (restBani == 0L) principal.postDelayed({ if (dialog.isShowing && !isDestroyed) dialog.dismiss() }, 5_000)
    }

    private fun anuleazaBonDeschis() {
        if (ocupat) return
        ocupat = true
        val asteptare = Ui.asteptare(this, "Se anulează bonul deschis…")
        Imprimanta.ruleaza({ casa -> casa().anuleazaBon() }) { r ->
            ocupat = false
            asteptare.dismiss()
            r.onSuccess { Ui.mesaj(this, "Bonul deschis a fost anulat", "Acum puteți emite bonul din nou.") }
            r.onFailure { e -> Ui.mesaj(this, "Bonul nu a putut fi anulat", mesajEroare(e) + "\n\nAnulați-l de la tastatura casei de marcat sau chemați tehnicianul.", EmitereBon.detaliu(e), Ui.ROSU) }
        }
    }

    private fun mesajEroare(e: Throwable): String = if (e is ExceptieConectare) e.message ?: "" else EmitereBon.mesajPentru(e)

    /**
     * Un bon a rămas nelămurit (legătură ruptă la închidere sau aplicație repornită în timpul
     * unui bon). Întrebăm aparatul ce s-a întâmplat; până atunci nu se emite alt bon.
     */
    private fun lamuresteBonul(automat: Boolean) {
        if (ocupat || dialogRecuperare?.isShowing == true) return
        ocupat = true
        val asteptare = Ui.asteptare(this, "Se verifică ultimul bon pe casa de marcat…")
        val baza = App.bazaDate(this)
        Imprimanta.ruleaza({ casa -> EmitereBon(casa(), baza).recupereaza() }) { r ->
            ocupat = false
            asteptare.dismiss()
            actualizeazaAntet()
            r.onSuccess { rezultat ->
                when (rezultat) {
                    is RezultatRecuperare.NimicDeFacut -> {}
                    is RezultatRecuperare.Emis -> {
                        // Coșul de pe ecran este cel al bonului confirmat (nu s-a putut vinde altceva între timp).
                        bonEmis(rezultat.numarBon, rezultat.bon.cerere.totalBani, rezultat.bon.restClientBani, rezultat.bon.cerere.plati)
                    }
                    is RezultatRecuperare.Neemis -> Ui.mesaj(this, "Bonul nu a fost emis", rezultat.mesaj + "\n\nDacă produsele sunt încă în coș, puteți emite bonul din nou.")
                    is RezultatRecuperare.Blocat -> dialogRecuperare = Ui.mesaj(this, "Bon rămas deschis", rezultat.mesaj + "\n\nÎnchideți-l sau anulați-l de la tastatura casei de marcat, apoi apăsați „Verifică din nou”.",
                        rezultat.detaliu, Ui.ROSU, butonPrincipal = "Verifică din nou", anulabil = false) { lamuresteBonul(false) }
                    is RezultatRecuperare.Nelamurit -> intreabaVanzatorul(rezultat)
                }
            }
            r.onFailure { e ->
                dialogRecuperare = Ui.mesaj(
                    this, "Ultimul bon este nelămurit",
                    "Casa de marcat nu răspunde, așa că nu se știe dacă ultimul bon (" +
                        Bani.afiseaza(baza.citeste()?.cerere?.totalBani ?: 0) + ") a ieșit.\n\n" +
                        "Verificați că aparatul este pornit și aproape de tabletă, apoi apăsați „Verifică din nou”. " +
                        "Până atunci nu se poate emite alt bon.",
                    EmitereBon.detaliu(e), Ui.ROSU, butonPrincipal = "Verifică din nou", anulabil = false,
                    butonSecundar = if (automat) "Mai târziu" else null,
                ) { lamuresteBonul(false) }
            }
        }
    }

    /** Aparatul nu a putut lămuri: vânzătorul se uită la rola de hârtie și decide. */
    private fun intreabaVanzatorul(r: RezultatRecuperare.Nelamurit) {
        val baza = App.bazaDate(this)
        val totalBon = Bani.afiseaza(r.bon.cerere.totalBani)
        dialogRecuperare = Ui.mesaj(
            this, "A ieșit bonul de $totalBon?",
            "Casa de marcat nu poate confirma singură. Ultimul bon pe care îl arată este nr. ${r.stare.numar}, " +
                "în valoare de ${Bani.afiseaza(r.stare.sumaBani)}.\n\n" +
                "Uitați-vă la rola de hârtie: a ieșit un bon fiscal de $totalBon pentru această vânzare?",
            "așteptat nr. ${r.bon.numarAsteptat}, înainte ${r.bon.numarInainte}; aparat: nr. ${r.stare.numar}, ${r.stare.sumaBani} bani, deschis=${r.stare.deschis}",
            butonPrincipal = "Da, a ieșit", butonSecundar = "Nu a ieșit", anulabil = false,
            laSecundar = {
                baza.sterge()
                Ui.mesaj(this, "Bonul nu a fost emis", "Vânzarea nu a fost înregistrată. Dacă produsele sunt încă în coș, puteți emite bonul din nou.")
            },
        ) {
            val camp = Ui.camp(this, "Numărul bonului de pe hârtie", r.bon.numarAsteptat?.toString().orEmpty(), InputType.TYPE_CLASS_NUMBER)
            val continut = Ui.vertical(this).apply { setPadding(Ui.dp(this@PosActivity, 28), Ui.dp(this@PosActivity, 24), Ui.dp(this@PosActivity, 28), Ui.dp(this@PosActivity, 20)) }
            continut.addView(Ui.text(this, "Numărul bonului", 22f, Ui.BLEUMARIN, gros = true))
            continut.addView(Ui.text(this, "Scrieți numărul bonului fiscal așa cum apare pe hârtie.", 16f, Ui.GRI), Ui.lp().margini(this, sus = 8, jos = 14))
            continut.addView(camp)
            val d = AlertDialog.Builder(this).setView(continut).setCancelable(false).create()
            continut.addView(
                Ui.buton(this, "Înregistrează vânzarea") {
                    val numar = camp.text.toString().trim().toLongOrNull()
                    if (numar == null || numar <= 0) { camp.error = "Număr nevalid"; return@buton }
                    d.dismiss()
                    EmitereBon.confirmaManual(baza, numar)
                    bonEmis(numar, r.bon.cerere.totalBani, r.bon.restClientBani)
                },
                Ui.lp().margini(this, sus = 18),
            )
            d.window?.setBackgroundDrawable(Ui.fond(Ui.ALB, 22, this))
            d.show()
            d.window?.setLayout(Ui.dp(this, 480), Ui.WRAP)
        }
    }

    // ------------------------------------------------------------------ rapoarte

    private fun rapoarte() {
        if (ocupat) return
        if (App.bazaDate(this).citeste() != null) { lamuresteBonul(automat = false); return }
        val c = this
        val continut = Ui.vertical(c).apply { setPadding(Ui.dp(c, 28), Ui.dp(c, 24), Ui.dp(c, 28), Ui.dp(c, 22)) }
        continut.addView(Ui.text(c, "Rapoarte", 24f, Ui.BLEUMARIN, gros = true))
        val dialog = AlertDialog.Builder(c).setView(continut).create()
        continut.addView(Ui.text(c, "Raportul X arată vânzările de până acum și nu închide nimic.", 16f, Ui.GRI), Ui.lp().margini(c, sus = 14))
        continut.addView(Ui.buton(c, "Raport X", Ui.ALB, Ui.BLEUMARIN, 20f, contur = Ui.BLEUMARIN) { dialog.dismiss(); raport(TipRaport.X) }, Ui.lp().margini(c, sus = 8))
        continut.addView(Ui.text(c, "Raportul Z închide ziua fiscală. Se scoate o singură dată, la sfârșitul programului.", 16f, Ui.GRI), Ui.lp().margini(c, sus = 20))
        continut.addView(
            Ui.buton(c, "Raport Z — închide ziua", Ui.BLEUMARIN, Ui.ALB, 20f) {
                dialog.dismiss()
                Ui.mesaj(
                    c, "Scoateți Raportul Z?",
                    "Raportul Z închide ziua fiscală pe casa de marcat: totalurile zilei se scriu în memoria fiscală și se pun pe zero. " +
                        "Operațiunea nu poate fi anulată.\n\nScoateți-l doar la sfârșitul programului, după ultimul client.",
                    butonPrincipal = "Da, închide ziua", butonSecundar = "Renunță",
                ) { raport(TipRaport.Z) }
            },
            Ui.lp().margini(c, sus = 8),
        )
        continut.addView(Ui.text(c, "Numerar pus în sertar sau scos din sertar (de exemplu fondul de dimineață). Cere codul de service.", 16f, Ui.GRI), Ui.lp().margini(c, sus = 20))
        continut.addView(
            Ui.buton(c, "Intrare / ieșire de numerar", Ui.ALB, Ui.BLEUMARIN, 20f, contur = Ui.BLEUMARIN) {
                dialog.dismiss()
                val setari = App.setari(c)
                if (!setari.areCodService) { cereCodServiceNou(); return@buton }
                Ui.cereCod(c, "Cod de service", "Intrările și ieșirile de numerar sunt doar pentru administrator.") { cod ->
                    if (setari.verificaCodService(cod)) numerarInSertar() else Toast.makeText(c, "Cod greșit", Toast.LENGTH_LONG).show()
                }
            },
            Ui.lp().margini(c, sus = 8),
        )
        dialog.window?.setBackgroundDrawable(Ui.fond(Ui.ALB, 22, c))
        dialog.show()
        dialog.window?.setLayout(Ui.dp(c, 560), Ui.WRAP)
    }

    // ------------------------------------------------------------------ numerar în sertar

    /** Intrare/ieșire de numerar (comanda 70). Se notează doar local; serverul nu are un punct pentru ele. */
    private fun numerarInSertar() {
        val c = this
        val baza = App.bazaDate(c)
        val continut = Ui.vertical(c).apply { setPadding(Ui.dp(c, 28), Ui.dp(c, 24), Ui.dp(c, 28), Ui.dp(c, 22)) }
        continut.addView(Ui.text(c, "Numerar în sertar", 24f, Ui.BLEUMARIN, gros = true))
        continut.addView(
            Ui.text(c, "Casa de marcat tipărește un bon de serviciu pentru fiecare operațiune. Operațiunile se notează doar pe această tabletă; nu se trimit la server.", 16f, Ui.GRI),
            Ui.lp().margini(c, sus = 10),
        )
        val dialog = AlertDialog.Builder(c).setView(ScrollView(c).apply { addView(continut) }).create()
        val rand = Ui.orizontal(c)
        rand.addView(Ui.buton(c, "Intrare de numerar", Ui.BLEUMARIN, Ui.ALB, 19f) { dialog.dismiss(); cereSumaNumerar(intrare = true) }, Ui.lp(0, Ui.WRAP, 1f).margini(c, dreapta = 6))
        rand.addView(Ui.buton(c, "Ieșire de numerar", Ui.ALB, Ui.BLEUMARIN, 19f, contur = Ui.BLEUMARIN) { dialog.dismiss(); cereSumaNumerar(intrare = false) }, Ui.lp(0, Ui.WRAP, 1f).margini(c, stanga = 6))
        continut.addView(rand, Ui.lp().margini(c, sus = 16))
        val miscari = try { baza.miscariNumerar(12) } catch (_: Exception) { emptyList() }
        if (miscari.isNotEmpty()) {
            val format = SimpleDateFormat("dd.MM.yyyy HH:mm", Locale.US)
            continut.addView(Ui.text(c, "ULTIMELE OPERAȚIUNI DE PE ACEASTĂ TABLETĂ", 12f, Ui.GRI, gros = true).apply { letterSpacing = 0.1f }, Ui.lp().margini(c, sus = 20))
            continut.addView(
                Ui.text(c, miscari.joinToString("\n") { m ->
                    format.format(Date(m.la)) + "   " + (if (m.sumaBani >= 0) "intrare  " else "ieșire   ") + Bani.afiseaza(Math.abs(m.sumaBani)) +
                        (m.inSertarBani?.let { "   (în sertar după: " + Bani.afiseaza(it) + ")" } ?: "") + (m.nota?.let { "   $it" } ?: "")
                }, 14f).apply { typeface = Typeface.MONOSPACE; setLineSpacing(0f, 1.25f) },
                Ui.lp().margini(c, sus = 6),
            )
        }
        dialog.window?.setBackgroundDrawable(Ui.fond(Ui.ALB, 22, c))
        dialog.show()
        dialog.window?.setLayout(minOf(Ui.dp(c, 700), resources.displayMetrics.widthPixels - Ui.dp(c, 40)), Ui.WRAP)
    }

    private fun cereSumaNumerar(intrare: Boolean) {
        val ce = if (intrare) "Intrare de numerar" else "Ieșire de numerar"
        Ui.cereSuma(
            this, ce,
            if (intrare) "Scrieți suma care se PUNE în sertar." else "Scrieți suma care se SCOATE din sertar.",
            "Continuă",
            verifica = { s -> if (s == null || s <= 0) "Scrieți suma" to false else "" to true },
        ) { suma ->
            Ui.mesaj(
                this, "$ce — " + Bani.afiseaza(suma) + "?",
                "Casa de marcat va înregistra operațiunea și va tipări un bon de serviciu. Operațiunea nu poate fi anulată din aplicație.",
                butonPrincipal = "Da, înregistrează", butonSecundar = "Renunță",
            ) { miscareNumerar(if (intrare) suma else -suma) }
        }
    }

    private fun miscareNumerar(sumaBani: Long) {
        if (ocupat) return
        if (App.bazaDate(this).citeste() != null) { lamuresteBonul(automat = false); return }
        ocupat = true
        val asteptare = Ui.asteptare(this, "Se înregistrează pe casa de marcat…")
        val baza = App.bazaDate(this)
        Imprimanta.ruleaza({ casa ->
            val r = casa().miscareNumerar(sumaBani)
            // Aparatul a confirmat: abia acum se notează local.
            baza.adaugaMiscareNumerar(sumaBani, r.rezultat.inSertarBani, if (r.recuperat) "confirmată după întreruperea legăturii" else null)
            r
        }) { r ->
            ocupat = false
            asteptare.dismiss()
            actualizeazaAntet()
            val ce = if (sumaBani > 0) "Intrarea" else "Ieșirea"
            r.onSuccess { m ->
                Ui.mesaj(this, "$ce de numerar a fost înregistrată",
                    "Suma: ${Bani.afiseaza(Math.abs(sumaBani))}\nNumerar în sertar acum: ${Bani.afiseaza(m.rezultat.inSertarBani)}\n" +
                        "Intrări azi: ${Bani.afiseaza(m.rezultat.intrariBani)}  ·  Ieșiri azi: ${Bani.afiseaza(m.rezultat.iesiriBani)}" +
                        if (m.recuperat) "\n\nLegătura s-a întrerupt în timpul operațiunii; casa de marcat a confirmat că a fost făcută." else "")
            }
            r.onFailure { e ->
                val nesigur = e is ExceptieLegatura && e.cerereTrimisa
                if (nesigur) {
                    try { baza.adaugaMiscareNumerar(sumaBani, null, "NELĂMURITĂ: legătură întreruptă, de verificat pe hârtie") } catch (_: Exception) {}
                }
                Ui.mesaj(
                    this, if (nesigur) "Operațiunea este nelămurită" else "$ce de numerar NU a fost înregistrată",
                    if (nesigur) {
                        "Legătura cu casa de marcat s-a întrerupt și nu se știe dacă operațiunea a fost făcută. " +
                            "Verificați dacă a ieșit bonul de serviciu. Dacă a ieșit, NU repetați operațiunea."
                    } else {
                        mesajEroare(e) + "\n\nNu s-a schimbat nimic pe casa de marcat."
                    },
                    EmitereBon.detaliu(e), Ui.ROSU,
                )
            }
        }
    }

    private class RezultatZ(val raport: RezultatRaport, val recuperat: Boolean)

    private fun raport(tip: TipRaport) {
        if (ocupat) return
        ocupat = true
        val asteptare = Ui.asteptare(this, if (tip == TipRaport.Z) "Se scoate Raportul Z…" else "Se scoate Raportul X…")
        val baza = App.bazaDate(this)
        val setari = App.setari(this)
        Imprimanta.ruleaza({ casa ->
            if (tip == TipRaport.X) {
                RezultatZ(casa().raport(TipRaport.X), false)
            } else {
                raportZ(casa, baza.bonuriDupa(setari.ultimulZLa)) { numar, json ->
                    baza.adaugaRaportZ(numar, json)
                    setari.ultimulZLa = System.currentTimeMillis()
                }
            }
        }) { r ->
            ocupat = false
            asteptare.dismiss()
            actualizeazaAntet()
            r.onSuccess { z ->
                val detalii = z.raport.peGrupe.filter { it.value != 0L }.entries.joinToString("\n") { "Grupa ${it.key}: ${Bani.afiseaza(it.value)}" }
                if (tip == TipRaport.Z) {
                    Sincronizare.acum()
                    Ui.mesaj(this, "Raportul Z nr. ${z.raport.numar} a fost scos",
                        "Total zi: ${Bani.afiseaza(z.raport.totalBani)}\n$detalii\n\nRaportul se trimite la server automat." +
                            if (z.recuperat) "\n\nLegătura s-a întrerupt în timpul raportului; datele au fost citite din memoria fiscală." else "")
                } else {
                    Ui.mesaj(this, "Raportul X a fost tipărit", "Total până acum: ${Bani.afiseaza(z.raport.totalBani)}\n$detalii")
                }
            }
            r.onFailure { e ->
                val nesigur = tip == TipRaport.Z && e is ExceptieLegatura && e.cerereTrimisa
                Ui.mesaj(
                    this, if (nesigur) "Raportul Z este nelămurit" else "Raportul nu a fost scos",
                    if (nesigur) {
                        "Legătura cu casa de marcat s-a întrerupt în timpul Raportului Z. Verificați pe rola de hârtie dacă raportul a ieșit. " +
                            "Dacă a ieșit, NU îl scoateți din nou: după reconectare folosiți „Retrimite ultimul Raport Z” din Setări."
                    } else {
                        mesajEroare(e)
                    },
                    EmitereBon.detaliu(e), Ui.ROSU,
                )
            }
        }
    }

    private fun deschideSetari() {
        if (ocupat) return
        val setari = App.setari(this)
        if (!setari.areCodService) { cereCodServiceNou(); return }
        Ui.cereCod(this, "Cod de service", "Setările sunt doar pentru administrator și tehnician.") { cod ->
            if (setari.verificaCodService(cod)) startActivity(Intent(this, SetariActivity::class.java))
            else Toast.makeText(this, "Cod greșit", Toast.LENGTH_LONG).show()
        }
    }

    private var seCereCod = false

    private fun cereCodServiceNou() {
        if (seCereCod) return
        seCereCod = true
        Ui.mesaj(
            this, "Alegeți un cod de service",
            "Codul de service (4–6 cifre) protejează ecranul de Setări: alegerea casei de marcat, parola operatorului și legătura cu serverul. " +
                "Notați-l și păstrați-l la administrator.",
            butonPrincipal = "Alege codul", anulabil = false,
        ) {
            seCereCod = false
            Ui.cereCod(this, "Cod de service nou", "Introduceți 4–6 cifre.") { cod ->
                if (!Regex("""\d{4,6}""").matches(cod)) {
                    Toast.makeText(this, "Codul trebuie să aibă între 4 și 6 cifre", Toast.LENGTH_LONG).show()
                    cereCodServiceNou()
                } else {
                    Ui.cereCod(this, "Repetați codul", "Introduceți încă o dată același cod.") { repetat ->
                        if (repetat == cod) {
                            App.setari(this).seteazaCodService(cod)
                            Toast.makeText(this, "Codul de service a fost salvat", Toast.LENGTH_LONG).show()
                            startActivity(Intent(this, SetariActivity::class.java))
                        } else {
                            Toast.makeText(this, "Codurile nu se potrivesc", Toast.LENGTH_LONG).show()
                            cereCodServiceNou()
                        }
                    }
                }
            }
        }
    }

    companion object {
        /**
         * Raportul Z, cu tot ce se poate citi de la aparat pentru server. Dacă legătura se rupe
         * după trimiterea comenzii, verifică în memoria fiscală (comanda 64) dacă raportul s-a făcut.
         */
        private fun raportZ(casa: () -> CasaDeMarcat, bonuriLocale: Int, inregistreaza: (Int, org.json.JSONObject) -> Unit): RezultatZ {
            val zi = try { casa().totaluriZi() } catch (e: ExceptieLegatura) { throw e } catch (_: Exception) { null }
            val inainte = casa().ultimulRaportZ()?.numar ?: 0
            var recuperat = false
            val raport = try {
                casa().raport(TipRaport.Z)
            } catch (e: ExceptieLegatura) {
                if (!e.cerereTrimisa) throw e
                // Nu știm dacă raportul s-a făcut: reconectăm și întrebăm memoria fiscală.
                val dupa = try { Thread.sleep(1500); casa().ultimulRaportZ() } catch (_: Exception) { null }
                if (dupa == null || dupa.numar <= inainte) throw e
                recuperat = true
                dupa
            }
            val azi = SimpleDateFormat("yyyy-MM-dd", Locale.US).format(Date())
            inregistreaza(raport.numar, Contract.raportZ(raport, azi, zi?.bonuri ?: bonuriLocale, zi?.numerarBani, zi?.cardBani))
            return RezultatZ(raport, recuperat)
        }
    }
}
