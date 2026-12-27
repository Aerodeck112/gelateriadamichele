package ro.gelateriadamichele.casa

import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

/**
 * Criptează secretele (tokenul serverului, parola operatorului) cu o cheie AES-256-GCM ținută
 * în Android Keystore. Cheia nu poate fi scoasă de pe tabletă.
 */
object Seif {
    private const val ALIAS = "casa_secret_v1"

    private fun cheie(): SecretKey {
        val depozit = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
        (depozit.getKey(ALIAS, null) as? SecretKey)?.let { return it }
        val generator = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore")
        generator.init(
            KeyGenParameterSpec.Builder(ALIAS, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                .setKeySize(256)
                .build(),
        )
        return generator.generateKey()
    }

    fun cripteaza(text: String): String {
        val cifru = Cipher.getInstance("AES/GCM/NoPadding")
        cifru.init(Cipher.ENCRYPT_MODE, cheie())
        val rezultat = cifru.iv + cifru.doFinal(text.toByteArray(Charsets.UTF_8))
        return Base64.encodeToString(rezultat, Base64.NO_WRAP)
    }

    /** Întoarce null dacă textul nu poate fi decriptat (cheie pierdută, date stricate). */
    fun decripteaza(criptat: String?): String? {
        if (criptat.isNullOrEmpty()) return null
        return try {
            val octeti = Base64.decode(criptat, Base64.NO_WRAP)
            val cifru = Cipher.getInstance("AES/GCM/NoPadding")
            cifru.init(Cipher.DECRYPT_MODE, cheie(), GCMParameterSpec(128, octeti, 0, 12))
            String(cifru.doFinal(octeti, 12, octeti.size - 12), Charsets.UTF_8)
        } catch (_: Exception) {
            null
        }
    }
}
