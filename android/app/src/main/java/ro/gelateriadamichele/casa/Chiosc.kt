package ro.gelateriadamichele.casa

import android.Manifest
import android.app.Activity
import android.app.ActivityManager
import android.app.admin.DevicePolicyManager
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.os.BatteryManager
import android.os.Build
import android.os.PersistableBundle
import android.os.UserManager
import android.provider.Settings
import ro.gelateriadamichele.casa.server.ClientApi
import ro.gelateriadamichele.casa.ui.PosActivity

/**
 * Modul chioșc: când aplicația este proprietarul dispozitivului (device owner), tableta rulează
 * doar această aplicație. Fără drepturi de proprietar, aplicația funcționează normal, dar cu
 * banda „Mod chioșc inactiv”.
 *
 * Ieșirea documentată: când serverul revocă dispozitivul, ecranul „Dispozitiv revocat” are un
 * buton care apelează [elibereaza]. Resetarea din fabrică din recovery NU este blocată.
 */
object Chiosc {
    private val RESTRICTII = listOf(
        UserManager.DISALLOW_SAFE_BOOT,
        UserManager.DISALLOW_ADD_USER,
        UserManager.DISALLOW_INSTALL_UNKNOWN_SOURCES,
        UserManager.DISALLOW_MOUNT_PHYSICAL_MEDIA,
        UserManager.DISALLOW_USB_FILE_TRANSFER,
        UserManager.DISALLOW_CONFIG_DATE_TIME,
    )

    private fun dpm(c: Context) = c.getSystemService(Context.DEVICE_POLICY_SERVICE) as DevicePolicyManager
    fun admin(c: Context) = ComponentName(c, AdminReceiver::class.java)

    fun esteProprietar(c: Context): Boolean = dpm(c).isDeviceOwnerApp(c.packageName)

    /** Aplică politicile de chioșc. Fără efect dacă aplicația nu este proprietarul dispozitivului. */
    fun aplicaPolitici(c: Context) {
        if (!esteProprietar(c)) return
        val dpm = dpm(c)
        val admin = admin(c)
        try {
            // Aplicația noastră + setările sistemului (doar pentru asocierea Bluetooth, deschise
            // din ecranul de Setări protejat cu codul de service).
            dpm.setLockTaskPackages(admin, arrayOf(c.packageName, "com.android.settings"))
            dpm.setLockTaskFeatures(admin, DevicePolicyManager.LOCK_TASK_FEATURE_GLOBAL_ACTIONS)

            // Ecranul „Acasă” al tabletei devine ecranul de vânzare.
            val filtru = IntentFilter(Intent.ACTION_MAIN).apply {
                addCategory(Intent.CATEGORY_HOME)
                addCategory(Intent.CATEGORY_DEFAULT)
            }
            dpm.addPersistentPreferredActivity(admin, filtru, ComponentName(c, PosActivity::class.java))

            for (r in RESTRICTII) dpm.addUserRestriction(admin, r)

            // Ecranul rămâne aprins cât timp tableta este la încărcător.
            dpm.setGlobalSetting(
                admin, Settings.Global.STAY_ON_WHILE_PLUGGED_IN,
                (BatteryManager.BATTERY_PLUGGED_AC or BatteryManager.BATTERY_PLUGGED_USB or BatteryManager.BATTERY_PLUGGED_WIRELESS).toString(),
            )
            dpm.setKeyguardDisabled(admin, true)

            // Permisiunea Bluetooth se acordă fără dialog.
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
                dpm.setPermissionGrantState(
                    admin, c.packageName, Manifest.permission.BLUETOOTH_CONNECT,
                    DevicePolicyManager.PERMISSION_GRANT_STATE_GRANTED,
                )
            }
        } catch (_: SecurityException) {
            // Unele versiuni de sistem (MIUI/HyperOS) pot refuza anumite politici; restul rămân aplicate.
        }
    }

    /** Pornește blocarea pe aplicație (lock task), dacă se poate. */
    fun blocheaza(a: Activity) {
        if (!esteProprietar(a) || !dpm(a).isLockTaskPermitted(a.packageName)) return
        val am = a.getSystemService(Context.ACTIVITY_SERVICE) as ActivityManager
        if (am.lockTaskModeState == ActivityManager.LOCK_TASK_MODE_NONE) {
            try { a.startLockTask() } catch (_: Exception) {}
        }
    }

    /** Scoate temporar blocarea (pentru tehnician); revine la următoarea deschidere a ecranului de vânzare. */
    fun deblocheazaTemporar(a: Activity) {
        try { a.stopLockTask() } catch (_: Exception) {}
    }

    /**
     * Renunță definitiv la administrarea tabletei: scoate blocarea, restricțiile și dreptul de
     * proprietar, ca tableta să poată fi refolosită. Folosit doar din ecranul „Dispozitiv revocat”.
     */
    fun elibereaza(a: Activity) {
        try { a.stopLockTask() } catch (_: Exception) {}
        if (!esteProprietar(a)) return
        val dpm = dpm(a)
        val admin = admin(a)
        try {
            for (r in RESTRICTII) dpm.clearUserRestriction(admin, r)
            dpm.clearPackagePersistentPreferredActivities(admin, a.packageName)
            dpm.setLockTaskPackages(admin, arrayOf())
            dpm.setKeyguardDisabled(admin, false)
            dpm.setGlobalSetting(admin, Settings.Global.STAY_ON_WHILE_PLUGGED_IN, "0")
        } catch (_: Exception) {
        }
        @Suppress("DEPRECATION")
        dpm.clearDeviceOwnerApp(a.packageName)
    }

    /**
     * Citește adresa serverului și codul de activare din datele trimise prin codul QR de
     * provizionare și le păstrează până la activare.
     */
    fun pastreazaDateProvizionare(c: Context, intent: Intent?) {
        val pachet: PersistableBundle = (if (Build.VERSION.SDK_INT >= 33) {
            intent?.getParcelableExtra(DevicePolicyManager.EXTRA_PROVISIONING_ADMIN_EXTRAS_BUNDLE, PersistableBundle::class.java)
        } else {
            @Suppress("DEPRECATION")
            intent?.getParcelableExtra(DevicePolicyManager.EXTRA_PROVISIONING_ADMIN_EXTRAS_BUNDLE)
        }) ?: return
        val setari = App.setari(c)
        if (setari.esteActivat) return
        val server = pachet.getString("server").orEmpty()
        val cod = pachet.getString("cod").orEmpty().filter { it.isDigit() }
        try {
            if (server.isNotBlank()) setari.server = ClientApi.normalizeazaServer(server, BuildConfig.DEBUG)
        } catch (_: IllegalArgumentException) {
            // Adresă nevalidă în QR: operatorul o va introduce de mână în ecranul de activare.
        }
        if (cod.isNotEmpty()) setari.codProvizionare = cod
    }
}
