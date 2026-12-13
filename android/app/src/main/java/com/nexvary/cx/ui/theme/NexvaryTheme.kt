package com.nexvary.cx.ui.theme

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.darkColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color

val NxGreen = Color(0xFF00E676)
val NxPink = Color(0xFFFF2D78)
val NxBlue = Color(0xFF0A7FFF)
val NxGold = Color(0xFFC8A550)
val NxBg = Color(0xFF080810)
val NxBgElevated = Color(0xFF0F0F1A)
val NxBgCard = Color(0xFF13131F)
val NxSilver = Color(0xFFB8C0CC)
val NxError = Color(0xFFE02020)

private val NexvaryColorScheme = darkColorScheme(
    primary = NxGreen,
    onPrimary = Color.Black,
    secondary = NxPink,
    onSecondary = Color.White,
    tertiary = NxBlue,
    onTertiary = Color.White,
    background = NxBg,
    onBackground = NxSilver,
    surface = NxBgCard,
    onSurface = NxSilver,
    surfaceVariant = NxBgElevated,
    onSurfaceVariant = Color(0xFF8890A0),
    error = NxError,
    onError = Color.White,
)

@Composable
fun NexvaryTheme(content: @Composable () -> Unit) {
    MaterialTheme(
        colorScheme = NexvaryColorScheme,
        content = content,
    )
}


@Composable
fun PhoneTheme(mode: Int, content: @Composable () -> Unit) {
    val dark = when (mode) {
        1 -> false
        2 -> true
        else -> androidx.compose.foundation.isSystemInDarkTheme()
    }
    val colors = if (dark) NexvaryColorScheme.copy(
        primary = Color(0xFF6BDDD4), background = Color(0xFF0B1524), surface = Color(0xFF122033),
        surfaceVariant = Color(0xFF1C3048), onSurface = Color(0xFFE5F1FF),
        onBackground = Color(0xFFE5F1FF), onSurfaceVariant = Color(0xFFB5CCE3)
    ) else androidx.compose.material3.lightColorScheme(
        primary = Color(0xFF00665F), background = Color(0xFFF3F7FB), surface = Color.White,
        surfaceVariant = Color(0xFFE0EEF7), onSurface = Color(0xFF11283D),
        onBackground = Color(0xFF11283D), onSurfaceVariant = Color(0xFF455F75)
    )
    MaterialTheme(colorScheme = colors, content = content)
}
