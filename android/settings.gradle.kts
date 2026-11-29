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
        // The live instrumentation runner repeatedly received HTTP 429 for this legacy Espresso dependency.
        exclusiveContent {
            forRepository {
                maven("https://maven-central.storage-download.googleapis.com/maven2")
            }
            filter {
                includeVersion("org.hamcrest", "hamcrest-library", "1.3")
            }
        }
        google()
        mavenCentral()
        maven("https://download.linphone.org/releases/android/maven_repository/")
    }
}

rootProject.name = "nexvary-cx"
include(":app")
