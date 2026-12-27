import java.util.Properties

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

// Semnarea de producție. Calea și parolele keystore-ului vin DOAR din variabile de mediu
// (GDM_KEYSTORE, GDM_KEYSTORE_PAROLA, GDM_CHEIE_ALIAS, GDM_CHEIE_PAROLA) sau din fișierul
// keystore.properties, care NU se află în Git. Variabilele de mediu au întâietate.
// Vezi semnare.md și construieste-release.sh.
val fisierSemnare = rootProject.file("keystore.properties")
val semnare = Properties().apply {
    if (fisierSemnare.exists()) fisierSemnare.inputStream().use { load(it) }
}
fun valoareSemnare(mediu: String, cheie: String): String? =
    System.getenv(mediu)?.takeIf { it.isNotBlank() } ?: semnare.getProperty(cheie)?.takeIf { it.isNotBlank() }

val keystoreCale = valoareSemnare("GDM_KEYSTORE", "storeFile")
val keystoreParola = valoareSemnare("GDM_KEYSTORE_PAROLA", "storePassword")
val cheieAlias = valoareSemnare("GDM_CHEIE_ALIAS", "keyAlias")
val cheieParola = valoareSemnare("GDM_CHEIE_PAROLA", "keyPassword") ?: keystoreParola
val semnareCompleta = keystoreCale != null && keystoreParola != null && cheieAlias != null

// Versiunea se poate da și din linia de comandă: -PversiuneCod=2 -PversiuneNume=1.0.1
val versiuneCod = (findProperty("versiuneCod") as String?)?.toInt() ?: 1
val versiuneNume = (findProperty("versiuneNume") as String?) ?: "1.0.0"

android {
    namespace = "ro.gelateriadamichele.casa"
    compileSdk = 35

    defaultConfig {
        applicationId = "ro.gelateriadamichele.casa"
        minSdk = 28
        targetSdk = 35
        versionCode = versiuneCod
        versionName = versiuneNume
    }

    signingConfigs {
        if (semnareCompleta) {
            create("productie") {
                // Cale absolută sau relativă la directorul android/.
                storeFile = rootProject.file(keystoreCale!!)
                storePassword = keystoreParola
                keyAlias = cheieAlias
                keyPassword = cheieParola
            }
        }
    }

    buildTypes {
        release {
            // Fără R8/minify: aplicația nu are biblioteci terțe, câștigul ar fi mic, iar un APK
            // neofuscat dă urme de eroare lizibile în teren.
            isMinifyEnabled = false
            if (semnareCompleta) {
                signingConfig = signingConfigs.getByName("productie")
            }
        }
    }

    buildFeatures {
        buildConfig = true
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    lint {
        abortOnError = false
        checkReleaseBuilds = false
    }

    testOptions {
        unitTests.isReturnDefaultValues = true
    }
}

kotlin {
    jvmToolchain(21)
    compilerOptions {
        jvmTarget.set(org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17)
    }
}

dependencies {
    // Fără biblioteci terțe în aplicație: doar platforma Android și Kotlin.
    testImplementation("junit:junit:4.13.2")
    // org.json există pe Android; pe JVM (teste) avem nevoie de implementarea de referință.
    testImplementation("org.json:json:20240303")
}
