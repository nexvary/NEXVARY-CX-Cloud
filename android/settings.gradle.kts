pluginManagement {
    repositories {
        exclusiveContent {
            forRepository { mavenCentral() }
            filter {
                includeGroup("com.google.dagger.hilt.android")
                includeGroup("com.google.dagger")
            }
        }
        google()
        mavenCentral()
        gradlePluginPortal()
    }
}

dependencyResolutionManagement {
    repositoriesMode.set(RepositoriesMode.FAIL_ON_PROJECT_REPOS)
    repositories {
        // Keep the legacy Espresso dependency and its POM hierarchy on the same mirror.
        exclusiveContent {
            forRepository {
                maven("https://maven-central.storage-download.googleapis.com/maven2")
            }
            filter {
                includeVersion("org.hamcrest", "hamcrest-library", "1.3")
                includeVersion("org.hamcrest", "hamcrest-core", "1.3")
                includeVersion("org.hamcrest", "hamcrest-parent", "1.3")
            }
        }
        google()
        mavenCentral()
        maven("https://download.linphone.org/releases/android/maven_repository/")
    }
}

rootProject.name = "nexvary-cx"
include(":app")
