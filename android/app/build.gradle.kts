import java.util.Properties

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

// Semnarea de producție: fișierul keystore.properties NU se află în Git.
// Vezi README.md, secțiunea „APK semnat pentru producție”.
val fisierSemnare = rootProject.file("keystore.properties")
val semnare = Properties().apply {
    if (fisierSemnare.exists()) fisierSemnare.inputStream().use { load(it) }
}

android {
    namespace = "ro.gelateriadamichele.casa"
    compileSdk = 35

    defaultConfig {
        applicationId = "ro.gelateriadamichele.casa"
        minSdk = 28
        targetSdk = 35
        versionCode = 1
        versionName = "1.0.0"
    }

    signingConfigs {
        if (fisierSemnare.exists()) {
            create("productie") {
                storeFile = file(semnare.getProperty("storeFile"))
                storePassword = semnare.getProperty("storePassword")
                keyAlias = semnare.getProperty("keyAlias")
                keyPassword = semnare.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        release {
            isMinifyEnabled = false
            if (fisierSemnare.exists()) {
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
