package ro.gelateriadamichele.casa

import android.app.Activity
import android.app.admin.DeviceAdminReceiver
import android.app.admin.DevicePolicyManager
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.os.Bundle
import android.os.PersistableBundle
import ro.gelateriadamichele.casa.ui.PosActivity

/**
 * Receptorul de administrare a dispozitivului. Numele componentei trebuie să rămână exact
 * `ro.gelateriadamichele.casa/.AdminReceiver` (apare în codul QR de provizionare).
 */
class AdminReceiver : DeviceAdminReceiver() {
    override fun onProfileProvisioningComplete(context: Context, intent: Intent) {
        Chiosc.pastreazaDateProvizionare(context, intent)
        Chiosc.aplicaPolitici(context)
        context.startActivity(Intent(context, PosActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
    }

    override fun onEnabled(context: Context, intent: Intent) {
        Chiosc.aplicaPolitici(context)
    }
}

/**
 * Provizionare prin QR (Android 10+): sistemul întreabă ce fel de administrare dorim.
 * Răspundem „dispozitiv administrat complet” și dăm mai departe datele din QR.
 */
class ModProvizionareActivity : Activity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        Chiosc.pastreazaDateProvizionare(this, intent)
        val permise = intent.getIntegerArrayListExtra(DevicePolicyManager.EXTRA_PROVISIONING_ALLOWED_PROVISIONING_MODES)
        val mod = DevicePolicyManager.PROVISIONING_MODE_FULLY_MANAGED_DEVICE
        if (permise != null && permise.isNotEmpty() && !permise.contains(mod)) {
            // Sistemul nu permite administrarea completă (ex. tabletă deja configurată).
            setResult(RESULT_CANCELED)
            finish()
            return
        }
        val rezultat = Intent().putExtra(DevicePolicyManager.EXTRA_PROVISIONING_MODE, mod)
        @Suppress("DEPRECATION")
        intent.getParcelableExtra<PersistableBundle>(DevicePolicyManager.EXTRA_PROVISIONING_ADMIN_EXTRAS_BUNDLE)?.let {
            rezultat.putExtra(DevicePolicyManager.EXTRA_PROVISIONING_ADMIN_EXTRAS_BUNDLE, it)
        }
        setResult(RESULT_OK, rezultat)
        finish()
    }
}

/** Provizionare prin QR: ultimul pas, înainte de sfârșitul asistentului de configurare. */
class ConformitateActivity : Activity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        Chiosc.pastreazaDateProvizionare(this, intent)
        Chiosc.aplicaPolitici(this)
        setResult(RESULT_OK)
        finish()
    }
}

/** La pornirea tabletei (sau după actualizarea aplicației) redeschide ecranul de vânzare. */
class BootReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action != Intent.ACTION_BOOT_COMPLETED && intent.action != Intent.ACTION_MY_PACKAGE_REPLACED) return
        Chiosc.aplicaPolitici(context)
        if (intent.action == Intent.ACTION_MY_PACKAGE_REPLACED) Actualizare.dupaActualizare(context)
        if (Chiosc.esteProprietar(context)) {
            try {
                context.startActivity(Intent(context, PosActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
            } catch (_: Exception) {
                // Oricum aplicația este ecranul „Acasă”, deci sistemul o deschide singur.
            }
        }
    }
}
