package com.nexvary.cx

import androidx.compose.foundation.layout.*
import androidx.compose.material3.MaterialTheme
import androidx.compose.ui.Modifier
import androidx.compose.ui.test.*
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.unit.dp
import com.nexvary.cx.ui.call.CallFrame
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
        button.performClick()
        rule.runOnIdle { assertTrue(ended) }
    }

    @Test fun zeroReportedInset() = verify(0, 280, 420)
    @Test fun threeButtonNavigation() = verify(48, 280, 420)
    @Test fun shortViewportWithTallBar() = verify(80, 300, 240)
}
