import org.gradle.api.artifacts.component.ModuleComponentIdentifier
import org.gradle.api.artifacts.result.UnresolvedDependencyResult

plugins {
    alias(libs.plugins.android.application)
    alias(libs.plugins.kotlin.android)
    alias(libs.plugins.kotlin.compose)
    alias(libs.plugins.kotlin.kapt)
    alias(libs.plugins.kotlin.serialization)
    alias(libs.plugins.hilt.android)
}

android {
    namespace = "com.nexvary.cx"
    compileSdk = 35

    defaultConfig {
        val internalPhone = providers.gradleProperty("cxInternalPhone").orNull == "true"
        applicationId = if (internalPhone) "com.nexvary.cx.internal" else "com.nexvary.cx"
        minSdk = 26
        targetSdk = 35
        versionCode = if (internalPhone) 13 else 1
        versionName = if (internalPhone) "1.0.12 RC1" else "1.0.0"

        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
        vectorDrawables { useSupportLibrary = true }
        ndk { abiFilters += listOf("arm64-v8a", "x86_64") }
    }

    buildTypes {
        release {
            isMinifyEnabled = false
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
        }
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    kotlinOptions { jvmTarget = "17" }

    buildFeatures { compose = true }

    packaging {
        resources { excludes += "/META-INF/{AL2.0,LGPL2.1}" }
    }
}

dependencies {
    implementation(libs.androidx.core.ktx)
    implementation(libs.androidx.appcompat)
    implementation(libs.androidx.lifecycle.runtime.ktx)
    implementation(libs.androidx.lifecycle.viewmodel.compose)
    implementation(libs.androidx.lifecycle.runtime.compose)
    implementation(libs.androidx.activity.compose)
    implementation(libs.androidx.core.splashscreen)
    implementation("androidx.browser:browser:1.8.0")

    // Compose BOM
    implementation(platform(libs.androidx.compose.bom))
    implementation(libs.androidx.ui)
    implementation(libs.androidx.ui.graphics)
    implementation(libs.androidx.ui.tooling.preview)
    implementation(libs.androidx.material3)
    implementation(libs.androidx.material.icons.extended)
    implementation(libs.androidx.navigation.compose)

    // DI
    implementation(libs.hilt.android)
    kapt(libs.hilt.compiler)
    implementation(libs.androidx.hilt.navigation.compose)

    // Network
    implementation(libs.retrofit)
    implementation(libs.okhttp)
    implementation(libs.okhttp.logging)
    implementation(libs.retrofit.kotlinx.converter)
    implementation(libs.kotlinx.serialization.json)

    // Security
    implementation(libs.androidx.security.crypto)

    // SIP over TLS + SRTP via Linphone SDK
    implementation(libs.linphone.sdk)

    // QR
    implementation(libs.zxing.core)
    implementation(libs.camerax.core)
    implementation(libs.camerax.camera2)
    implementation(libs.camerax.lifecycle)
    implementation(libs.camerax.view)

    // Coroutines
    implementation(libs.kotlinx.coroutines.android)

    // Tests
    testImplementation(libs.junit)
    testImplementation(libs.kotlinx.coroutines.test)
    testImplementation(libs.okhttp.mockwebserver)
    testImplementation(libs.okhttp.tls)
    androidTestImplementation(libs.androidx.junit)
    androidTestImplementation(libs.androidx.espresso.core)
    androidTestImplementation(platform(libs.androidx.compose.bom))
    androidTestImplementation(libs.androidx.ui.test.junit4)
    debugImplementation(libs.androidx.ui.tooling)
    debugImplementation(libs.androidx.ui.test.manifest)
}

kapt { correctErrorTypes = true }

val releaseRuntimeInventory = layout.buildDirectory.file("reports/qualification/release-runtime-components.tsv")

tasks.register("writeReleaseRuntimeInventory") {
    group = "verification"
    description = "Record the resolved Android release runtime components."
    doNotTrackState("Resolve the release runtime graph each time the inventory is requested.")

    doLast {
        val graph = configurations.getByName("releaseRuntimeClasspath").incoming.resolutionResult
        val failures = graph.allDependencies.filterIsInstance<UnresolvedDependencyResult>()
        check(failures.isEmpty()) {
            "Could not resolve Android release dependencies: " + failures.joinToString { it.attempted.displayName }
        }
        val components = graph.allComponents.mapNotNull { it.id as? ModuleComponentIdentifier }
            .map { "${it.group}\t${it.module}\t${it.version}" }.distinct().sorted()
        check(components.isNotEmpty()) { "The Android release runtime component inventory is empty." }
        val output = releaseRuntimeInventory.get().asFile
        output.parentFile.mkdirs()
        output.writeText(components.joinToString("\n", prefix = "group\tartifact\tversion\n", postfix = "\n"))
    }
}
