package com.nexvary.cx

import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.performTextInput
import androidx.compose.ui.test.hasSetTextAction
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import com.nexvary.cx.data.PrivateRecording
import com.nexvary.cx.data.PrivateRecordingPage
import com.nexvary.cx.data.RecordingsApiService
import com.nexvary.cx.ui.server.RecordingsScreen
import com.nexvary.cx.ui.server.RecordingsViewModel
import java.io.IOException
import java.nio.ByteBuffer
import java.nio.ByteOrder
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.ResponseBody
import okhttp3.ResponseBody.Companion.toResponseBody
import org.junit.Rule
import org.junit.Test

class RecordingsScreenTest {
    @get:Rule val compose = createComposeRule()

    @Test
    fun playsPrivateAudioAndHandlesAnUnavailableRecording() {
        compose.setContent { RecordingsScreen(onBack = {}, viewModel = RecordingsViewModel(AudioFixture())) }
        awaitLabel("1001 to 1002")
        compose.onNodeWithText("Play recording").performClick()
        awaitLabel("This recording is unavailable.")
        compose.onNodeWithText("Play recording").performClick()
        awaitLabel("Playing recording")
        compose.onNodeWithText("Stop").performClick()
        awaitLabel("Play recording")
        awaitLabel("2026-01-01 · 5 seconds")
        compose.onNode(hasSetTextAction()).performTextInput("٧٧")
        awaitLabel("7711 to 1234")
    }

    private fun awaitLabel(label: String) {
        compose.waitUntil(10_000) { compose.onAllNodes(hasText(label)).fetchSemanticsNodes().size == 1 }
    }

    private class AudioFixture : RecordingsApiService {
        private var requests = 0

        override suspend fun search(filter: com.nexvary.cx.data.RecordingSearch): PrivateRecordingPage {
            check(filter.term == "77" && filter.page == 1)
            return PrivateRecordingPage(listOf(PrivateRecording("other", "7711", "1234", 7, "2026-01-02")), false)
        }

        override suspend fun list(page: Int) = PrivateRecordingPage(
            listOf(PrivateRecording("synthetic-recording", "1001", "1002", 5, "2026-01-01")), false,
        )

        override suspend fun audio(id: String, download: Boolean): ResponseBody {
            if (requests++ == 0) throw IOException("Synthetic unavailable recording")
            return syntheticPrivateWave()
        }
    }
}

internal fun syntheticPrivateWave(): ResponseBody {
    val audioBytes = 8_000 * 5 * 2
    val wave = ByteBuffer.allocate(44 + audioBytes).order(ByteOrder.LITTLE_ENDIAN)
        .put("RIFF".toByteArray()).putInt(36 + audioBytes)
        .put("WAVEfmt ".toByteArray()).putInt(16).putShort(1).putShort(1)
        .putInt(8_000).putInt(16_000).putShort(2).putShort(16)
        .put("data".toByteArray()).putInt(audioBytes).array()
    return wave.toResponseBody("audio/wav".toMediaType())
}
