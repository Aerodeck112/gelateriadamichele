package ro.gelateriadamichele.casa.ui

import android.app.Activity
import android.app.AlertDialog
import android.content.Context
import android.content.res.ColorStateList
import android.graphics.Color
import android.graphics.Typeface
import android.graphics.drawable.Drawable
import android.graphics.drawable.GradientDrawable
import android.graphics.drawable.RippleDrawable
import android.text.InputType
import android.util.TypedValue
import android.view.Gravity
import android.view.View
import android.view.ViewGroup
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView

/** Culorile și elementele vizuale comune (identitatea Gelateriei da Michele). */
object Ui {
    val BLEUMARIN = Color.parseColor("#0B2545")
    val BLEUMARIN_DESCHIS = Color.parseColor("#1B3A66")
    val ALB_CALD = Color.parseColor("#FAF9F7")
    val AURIU = Color.parseColor("#C9A227")
    val AURIU_PAL = Color.parseColor("#F6EFD6")
    val CERNEALA = Color.parseColor("#1B2430")
    val GRI = Color.parseColor("#6B7280")
    val LINIE = Color.parseColor("#E7E2DA")
    val VERDE = Color.parseColor("#1E7B4F")
    val ROSU = Color.parseColor("#B3261E")
    val ALB = Color.WHITE

    fun dp(c: Context, v: Int): Int =
        TypedValue.applyDimension(TypedValue.COMPLEX_UNIT_DIP, v.toFloat(), c.resources.displayMetrics).toInt()

    fun fond(culoare: Int, razaDp: Int, c: Context, contur: Int? = null, conturDp: Int = 1): GradientDrawable =
        GradientDrawable().apply {
            setColor(culoare)
            cornerRadius = dp(c, razaDp).toFloat()
            if (contur != null) setStroke(dp(c, conturDp), contur)
        }

    /** Fond cu efect de apăsare. */
    fun apasabil(culoare: Int, razaDp: Int, c: Context, contur: Int? = null): Drawable {
        val unda = if (esteDeschisa(culoare)) Color.argb(40, 11, 37, 69) else Color.argb(70, 255, 255, 255)
        return RippleDrawable(ColorStateList.valueOf(unda), fond(culoare, razaDp, c, contur), fond(Color.WHITE, razaDp, c))
    }

    fun esteDeschisa(culoare: Int): Boolean =
        (0.299 * Color.red(culoare) + 0.587 * Color.green(culoare) + 0.114 * Color.blue(culoare)) > 160

    fun text(c: Context, continut: String, sp: Float, culoare: Int = CERNEALA, gros: Boolean = false): TextView =
        TextView(c).apply {
            text = continut
            setTextSize(TypedValue.COMPLEX_UNIT_SP, sp)
            setTextColor(culoare)
            if (gros) typeface = Typeface.create("sans-serif-medium", Typeface.BOLD)
        }

    /** Buton mare, ușor de atins. */
    fun buton(c: Context, eticheta: String, culoare: Int = BLEUMARIN, culoareText: Int = ALB, sp: Float = 18f, contur: Int? = null, actiune: () -> Unit): TextView =
        text(c, eticheta, sp, culoareText, gros = true).apply {
            gravity = Gravity.CENTER
            background = apasabil(culoare, 14, c, contur)
            minHeight = dp(c, 56)
            setPadding(dp(c, 20), dp(c, 12), dp(c, 20), dp(c, 12))
            isClickable = true
            isFocusable = true
            setOnClickListener { actiune() }
        }

    fun activeaza(v: View, activ: Boolean) {
        v.isEnabled = activ
        v.alpha = if (activ) 1f else 0.4f
    }

    fun camp(c: Context, indiciu: String, valoare: String = "", tip: Int = InputType.TYPE_CLASS_TEXT): EditText =
        EditText(c).apply {
            hint = indiciu
            setText(valoare)
            inputType = tip
            setTextSize(TypedValue.COMPLEX_UNIT_SP, 18f)
            setTextColor(CERNEALA)
            setHintTextColor(GRI)
            background = fond(ALB, 12, c, LINIE)
            setPadding(dp(c, 16), dp(c, 14), dp(c, 16), dp(c, 14))
            isSingleLine = true
        }

    fun vertical(c: Context): LinearLayout = LinearLayout(c).apply { orientation = LinearLayout.VERTICAL }
    fun orizontal(c: Context): LinearLayout = LinearLayout(c).apply {
        orientation = LinearLayout.HORIZONTAL
        gravity = Gravity.CENTER_VERTICAL
    }

    fun lp(latime: Int = ViewGroup.LayoutParams.MATCH_PARENT, inaltime: Int = ViewGroup.LayoutParams.WRAP_CONTENT, pondere: Float = 0f) =
        LinearLayout.LayoutParams(latime, inaltime, pondere)

    fun LinearLayout.LayoutParams.margini(c: Context, stanga: Int = 0, sus: Int = 0, dreapta: Int = 0, jos: Int = 0): LinearLayout.LayoutParams {
        setMargins(dp(c, stanga), dp(c, sus), dp(c, dreapta), dp(c, jos))
        return this
    }

    const val WRAP = ViewGroup.LayoutParams.WRAP_CONTENT
    const val MATCH = ViewGroup.LayoutParams.MATCH_PARENT

    /** Card alb cu colțuri rotunjite și umbră discretă. */
    fun card(c: Context): LinearLayout = vertical(c).apply {
        background = fond(ALB, 18, c, LINIE)
        elevation = dp(c, 2).toFloat()
        setPadding(dp(c, 20), dp(c, 18), dp(c, 20), dp(c, 18))
    }

    /**
     * Dialog de mesaj: titlu, text pe înțelesul vânzătorului și, opțional, detalii tehnice
     * ascunse sub „Detalii pentru tehnician”.
     */
    fun mesaj(
        a: Activity,
        titlu: String,
        text: String,
        detaliu: String? = null,
        culoare: Int = BLEUMARIN,
        butonPrincipal: String = "Am înțeles",
        butonSecundar: String? = null,
        laSecundar: (() -> Unit)? = null,
        anulabil: Boolean = true,
        laPrincipal: (() -> Unit)? = null,
    ): AlertDialog {
        val continut = vertical(a).apply { setPadding(dp(a, 28), dp(a, 24), dp(a, 28), dp(a, 20)) }
        continut.addView(text(a, titlu, 24f, culoare, gros = true))
        continut.addView(text(a, text, 18f).apply { setLineSpacing(0f, 1.25f) }, lp().margini(a, sus = 12))
        if (!detaliu.isNullOrBlank()) {
            val detalii = text(a, detaliu, 13f, GRI).apply {
                typeface = Typeface.MONOSPACE
                visibility = View.GONE
                setTextIsSelectable(true)
                background = fond(ALB_CALD, 10, a, LINIE)
                setPadding(dp(a, 12), dp(a, 10), dp(a, 12), dp(a, 10))
            }
            val comutator = text(a, "▸ Detalii pentru tehnician", 14f, GRI).apply {
                setPadding(0, dp(a, 14), 0, dp(a, 8))
                setOnClickListener {
                    val ascuns = detalii.visibility == View.GONE
                    detalii.visibility = if (ascuns) View.VISIBLE else View.GONE
                    this.text = if (ascuns) "▾ Detalii pentru tehnician" else "▸ Detalii pentru tehnician"
                }
            }
            continut.addView(comutator)
            continut.addView(detalii)
        }
        val butoane = orizontal(a).apply { gravity = Gravity.END }
        val dialog = AlertDialog.Builder(a).setView(ScrollView(a).apply { addView(continut) }).setCancelable(anulabil).create()
        if (butonSecundar != null) {
            butoane.addView(
                buton(a, butonSecundar, ALB, BLEUMARIN, contur = BLEUMARIN) { dialog.dismiss(); laSecundar?.invoke() },
                lp(WRAP, WRAP).margini(a, dreapta = 12),
            )
        }
        butoane.addView(buton(a, butonPrincipal, culoare) { dialog.dismiss(); laPrincipal?.invoke() }, lp(WRAP, WRAP))
        continut.addView(butoane, lp().margini(a, sus = 22))
        dialog.window?.setBackgroundDrawable(fond(ALB, 22, a))
        if (!a.isFinishing && !a.isDestroyed) {
            dialog.show()
            dialog.window?.setLayout(minOf(dp(a, 640), a.resources.displayMetrics.widthPixels - dp(a, 48)), WRAP)
        }
        return dialog
    }

    /** Dialog „se lucrează”, care nu poate fi închis de vânzător. */
    fun asteptare(a: Activity, text: String): AlertDialog {
        val rand = orizontal(a).apply { setPadding(dp(a, 28), dp(a, 28), dp(a, 28), dp(a, 28)) }
        rand.addView(android.widget.ProgressBar(a).apply { indeterminateTintList = ColorStateList.valueOf(AURIU) }, lp(dp(a, 44), dp(a, 44)))
        rand.addView(text(a, text, 20f, BLEUMARIN, gros = true), lp(WRAP, WRAP).margini(a, stanga = 20))
        val dialog = AlertDialog.Builder(a).setView(rand).setCancelable(false).create()
        dialog.window?.setBackgroundDrawable(fond(ALB, 22, a))
        if (!a.isFinishing && !a.isDestroyed) dialog.show()
        return dialog
    }

    /**
     * Cere o sumă în lei, cu tastatură mare pe ecran. [verifica] primește suma în bani (null dacă
     * textul nu este o sumă) și întoarce textul de afișat sub sumă și dacă se poate continua.
     */
    fun cereSuma(
        a: Activity,
        titlu: String,
        explicatie: String,
        etichetaButon: String,
        verifica: (Long?) -> Pair<String, Boolean>,
        laSuma: (Long) -> Unit,
    ) {
        var tastat = ""
        val continut = vertical(a).apply { setPadding(dp(a, 28), dp(a, 22), dp(a, 28), dp(a, 22)) }
        continut.addView(text(a, titlu, 22f, BLEUMARIN, gros = true))
        val corp = orizontal(a).apply { gravity = Gravity.TOP }
        val stanga = vertical(a)
        stanga.addView(text(a, explicatie, 16f, GRI).apply { setLineSpacing(0f, 1.2f) })
        val suma = text(a, "", 34f, CERNEALA, gros = true).apply {
            background = fond(ALB_CALD, 12, a, LINIE)
            setPadding(dp(a, 16), dp(a, 10), dp(a, 16), dp(a, 10))
            gravity = Gravity.END
        }
        stanga.addView(suma, lp().margini(a, sus = 14))
        val stare = text(a, "", 18f, GRI, gros = true)
        stanga.addView(stare, lp().margini(a, sus = 12))
        corp.addView(stanga, lp(0, WRAP, 1f).margini(a, dreapta = 24))
        val taste = android.widget.GridLayout(a).apply { columnCount = 3 }
        corp.addView(taste, lp(WRAP, WRAP))
        continut.addView(corp, lp().margini(a, sus = 16))
        val dialog = AlertDialog.Builder(a).setView(continut).create()
        val continua = buton(a, etichetaButon, BLEUMARIN, ALB, 20f) {}
        fun actualizeaza() {
            suma.text = if (tastat.isEmpty()) "0,00 lei" else tastat.replace('.', ',') + " lei"
            suma.setTextColor(if (tastat.isEmpty()) GRI else CERNEALA)
            val (mesaj, bun) = verifica(if (tastat.isEmpty()) null else ro.gelateriadamichele.casa.nucleu.Bani.parseazaSuma(tastat))
            stare.text = mesaj
            stare.setTextColor(if (bun) VERDE else if (tastat.isEmpty()) GRI else ROSU)
            activeaza(continua, bun)
        }
        for (tasta in listOf("1", "2", "3", "4", "5", "6", "7", "8", "9", ",", "0", "⌫")) {
            val b = buton(a, tasta, ALB, BLEUMARIN, 24f, contur = LINIE) {
                when (tasta) {
                    "⌫" -> tastat = tastat.dropLast(1)
                    "," -> if (!tastat.contains('.') && tastat.isNotEmpty()) tastat += "."
                    else -> if (tastat.length < 9 && (tastat.substringAfter('.', "").length < 2 || !tastat.contains('.'))) tastat += tasta
                }
                actualizeaza()
            }
            taste.addView(b, android.widget.GridLayout.LayoutParams().apply {
                width = dp(a, 84); height = dp(a, 64)
                setMargins(dp(a, 4), dp(a, 4), dp(a, 4), dp(a, 4))
            })
        }
        val jos = orizontal(a).apply { gravity = Gravity.END }
        jos.addView(buton(a, "Înapoi", ALB, BLEUMARIN, 18f, contur = BLEUMARIN) { dialog.dismiss() }, lp(WRAP, WRAP).margini(a, dreapta = 12))
        continua.setOnClickListener {
            val s = ro.gelateriadamichele.casa.nucleu.Bani.parseazaSuma(tastat) ?: return@setOnClickListener
            if (!verifica(s).second) return@setOnClickListener
            dialog.dismiss()
            laSuma(s)
        }
        jos.addView(continua, lp(dp(a, 240), WRAP))
        continut.addView(jos, lp().margini(a, sus = 18))
        actualizeaza()
        dialog.window?.setBackgroundDrawable(fond(ALB, 22, a))
        if (a.isFinishing || a.isDestroyed) return
        dialog.show()
        dialog.window?.setLayout(minOf(dp(a, 760), a.resources.displayMetrics.widthPixels - dp(a, 40)), WRAP)
    }

    /** Cere un cod numeric (codul de service). */
    fun cereCod(a: Activity, titlu: String, explicatie: String, laCod: (String) -> Unit) {
        val camp = camp(a, "Cod", tip = InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_VARIATION_PASSWORD).apply {
            setTextSize(TypedValue.COMPLEX_UNIT_SP, 26f)
            gravity = Gravity.CENTER
            filters = arrayOf(android.text.InputFilter.LengthFilter(6))
        }
        val continut = vertical(a).apply { setPadding(dp(a, 28), dp(a, 24), dp(a, 28), dp(a, 20)) }
        continut.addView(text(a, titlu, 22f, BLEUMARIN, gros = true))
        continut.addView(text(a, explicatie, 16f, GRI), lp().margini(a, sus = 8, jos = 16))
        continut.addView(camp)
        val dialog = AlertDialog.Builder(a).setView(continut).create()
        val butoane = orizontal(a).apply { gravity = Gravity.END }
        butoane.addView(buton(a, "Renunță", ALB, BLEUMARIN, contur = BLEUMARIN) { dialog.dismiss() }, lp(WRAP, WRAP).margini(a, dreapta = 12))
        butoane.addView(buton(a, "Continuă") { dialog.dismiss(); laCod(camp.text.toString()) }, lp(WRAP, WRAP))
        continut.addView(butoane, lp().margini(a, sus = 20))
        dialog.window?.setBackgroundDrawable(fond(ALB, 22, a))
        dialog.window?.setSoftInputMode(android.view.WindowManager.LayoutParams.SOFT_INPUT_STATE_ALWAYS_VISIBLE)
        dialog.show()
        dialog.window?.setLayout(dp(a, 460), WRAP)
        camp.requestFocus()
    }
}
