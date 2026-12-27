package ro.gelateriadamichele.casa

import android.app.Application
import android.content.Context

class App : Application() {
    lateinit var setari: Setari
        private set
    lateinit var bazaDate: BazaDate
        private set

    override fun onCreate() {
        super.onCreate()
        setari = Setari(this)
        bazaDate = BazaDate(this)
        Chiosc.aplicaPolitici(this)
        Imprimanta.initializeaza(this)
        Sincronizare.porneste(this)
    }

    companion object {
        fun din(c: Context): App = c.applicationContext as App
        fun setari(c: Context): Setari = din(c).setari
        fun bazaDate(c: Context): BazaDate = din(c).bazaDate
    }
}
