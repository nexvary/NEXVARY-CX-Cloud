package com.nexvary.cx

import androidx.compose.foundation.layout.*
import androidx.compose.material3.MaterialTheme
import androidx.compose.ui.Modifier
import androidx.compose.ui.test.*
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.unit.dp
import com.nexvary.cx.ui.call.CallFrame
import com.nexvary.cx.ui.dialer.ExternalDialPad
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.ui.platform.LocalLayoutDirection
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.unit.Density
import androidx.compose.ui.unit.LayoutDirection
import org.junit.Rule
import org.junit.Test
import org.junit.Assert.*

class CallFrameTest {
    @get:Rule val rule = createComposeRule()

    private fun verify(bottom: Int, width: Int, height: Int) {
        var ended = false
        rule.setContent {
            MaterialTheme {
                Box(Modifier.size(width.dp, height.dp)) {
                    CallFrame({ ended = true }, WindowInsets(bottom = bottom.dp)) {
                        Spacer(Modifier.weight(1f))
                    }
                }
            }
        }
        val button = rule.onNode(hasClickAction()).assertIsDisplayed()
        val rect = button.fetchSemanticsNode().boundsInRoot
        with(rule.density) {
            assertTrue(rect.bottom <= (height - maxOf(bottom, 64)).dp.toPx() + 1f)
            assertTrue(rect.height >= 55.dp.toPx())
        }
        button.performTouchInput { click(center) }
        rule.runOnIdle { assertTrue(ended) }
    }

    @Test fun clipboardAndPrivacyInvalidateOldCallbacksEvenAfterRestoringTheDigits() {
        lateinit var clipboard: androidx.compose.ui.platform.ClipboardManager
        val replies = mutableListOf<() -> Boolean>()
        rule.setContent {
            clipboard = androidx.compose.ui.platform.LocalClipboardManager.current
            MaterialTheme {
                ExternalDialPad { current -> { _, _, _, _ -> replies.add(current) } }
            }
        }
        val field = rule.onNode(hasSetTextAction())
        val review = rule.onNodeWithTag("review-call")
        field.performTextReplacement("+12025550123")
        review.performScrollTo().performClick()
        rule.runOnIdle { clipboard.setText(androidx.compose.ui.text.AnnotatedString("invalid destination")) }
        rule.onNodeWithTag("paste-destination").performScrollTo().performClick()
        review.assertIsNotEnabled()
        assertEquals("", field.fetchSemanticsNode().config[androidx.compose.ui.semantics.SemanticsProperties.EditableText].text)
        field.performTextReplacement("+12025550123")
        review.performScrollTo().performClick()
        rule.onNode(isToggleable()).performScrollTo().performClick()
        review.performScrollTo().performClick()
        rule.runOnIdle {
            assertTrue(replies[2]())
            assertFalse(replies[1]())
            assertFalse(replies[0]())
        }
    }

    @Test fun rejectedInputClearsThePreviousDestination() {
        val reviews = mutableListOf<String>()
        rule.setContent {
            MaterialTheme {
                ExternalDialPad { { number, _, _, _ -> reviews.add(number) } }
            }
        }
        val field = rule.onNode(hasSetTextAction())
        val review = rule.onNodeWithTag("review-call")
        field.performTextReplacement("+١ (٢٠٢) ٥٥٥-٠١٢٣")
        rule.onNodeWithTag("normalized-number").assertExists()
        review.performScrollTo().assertIsEnabled().performClick()
        field.performTextReplacement("+12025550123x4")
        assertEquals("", field.fetchSemanticsNode().config[androidx.compose.ui.semantics.SemanticsProperties.EditableText].text)
        review.assertIsNotEnabled()
        field.performTextReplacement("+123456789012345")
        rule.onNodeWithText("6").performScrollTo().performClick()
        assertEquals("", field.fetchSemanticsNode().config[androidx.compose.ui.semantics.SemanticsProperties.EditableText].text)
        review.assertIsNotEnabled()
        rule.runOnIdle { assertEquals(listOf("+12025550123"), reviews) }
    }

    @Test fun systemInsetsWithLargeRtlText() {
        var ended = false
        rule.setContent {
            CompositionLocalProvider(
                LocalLayoutDirection provides LayoutDirection.Rtl,
                LocalDensity provides Density(LocalDensity.current.density, 1.8f)
            ) {
                MaterialTheme(colorScheme = androidx.compose.material3.darkColorScheme()) {
                    CallFrame({ ended = true }) { Spacer(Modifier.weight(1f)) }
                }
            }
        }
        val button = rule.onNode(hasClickAction()).assertIsDisplayed()
        val bounds = button.fetchSemanticsNode().boundsInRoot
        val root = rule.onRoot().fetchSemanticsNode().boundsInRoot
        assertTrue(root.bottom - bounds.bottom >= with(rule.density) { 64.dp.toPx() } - 1f)
        button.performTouchInput { click(center) }
        rule.runOnIdle { assertTrue(ended) }
    }

    @Test fun zeroReportedInset() = verify(0, 280, 420)
    @Test fun threeButtonNavigation() = verify(48, 280, 420)
    @Test fun shortViewportWithTallBar() = verify(80, 300, 240)
}
