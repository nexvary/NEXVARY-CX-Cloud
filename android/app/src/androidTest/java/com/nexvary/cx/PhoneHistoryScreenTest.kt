package com.nexvary.cx

import android.graphics.Bitmap
import androidx.compose.foundation.layout.*
import androidx.compose.material3.Surface
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.asAndroidBitmap
import androidx.compose.ui.platform.LocalLayoutDirection
import androidx.compose.ui.test.*
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.unit.LayoutDirection
import androidx.compose.ui.unit.dp
import androidx.test.platform.app.InstrumentationRegistry
import com.nexvary.cx.phone.*
import com.nexvary.cx.ui.theme.PhoneTheme
import org.junit.Assert.assertEquals
import org.junit.Rule
import org.junit.Test
import java.io.File

class PhoneHistoryScreenTest {
    @get:Rule val ui = createComposeRule()

    @Test fun reconnectedHistoryShowsOneFinalCostAndTheAnsweringGateway() {
        val pending = PhoneCall("receipt", "+201000000000", outgoing = true, internal = false,
            status = "answered", cause = "NORMAL_CLEARING", time = 1797353100L,
            duration = 3, talk = 3, settlement = "pending")
        val posted = pending.copy(settlement = "posted", cost = "0.600000 EUR", gateway = "Backup")
        var offline by mutableStateOf(false)
        var rows by mutableStateOf(listOf(pending))
        ui.setContent {
            CompositionLocalProvider(Arabic provides false) {
                PhoneTheme(1) {
                    Column(Modifier.fillMaxSize()) {
                        HistoryList(rows, emptyList(), false, offline, false, {
                            offline = false
                            rows = mergeHistory(emptyList(), listOf(pending, posted, posted))
                        }, {}, 0, {}) { _, _, _, _ -> error("Unexpected call") }
                    }
                }
            }
        }
        ui.onNodeWithContentDescription("Details").performClick()
        ui.onNodeWithText("Settlement pending").assertExists()
        ui.onNodeWithText("Close").performClick()
        ui.runOnIdle { offline = true; rows = emptyList() }
        ui.onNodeWithText("History unavailable. Check the session and retry.").assertExists()
        ui.onNodeWithContentDescription("Details").assertDoesNotExist()
        repeat(2) {
            ui.onNodeWithContentDescription("Refresh").performClick()
            ui.onAllNodesWithText("0.600000 EUR").assertCountEquals(1)
            ui.onNodeWithContentDescription("Details").performClick()
            ui.onNodeWithText("Gateway used · Backup").assertExists()
            ui.onNodeWithText("Final cost · \u20660.600000 EUR\u2069").assertExists()
            ui.onNodeWithText("Close").performClick()
        }
        ui.runOnIdle {
            rows = listOf(pending.copy(id = "failed", status = "failed", cause = "NETWORK_OUT_OF_ORDER",
                talk = 0, settlement = "nonbillable", sipFailure = 502))
        }
        ui.onNodeWithContentDescription("Details").performClick()
        ui.onNodeWithText("SIP 502", substring = true).assertExists()
        ui.onNodeWithText("NETWORK_OUT_OF_ORDER", substring = true).assertDoesNotExist()
    }

    @Test fun history() {
        val rows = listOf(
            PhoneCall("1","110",null,false,true,"missed","NO_ANSWER",1797354100,12,0),
            PhoneCall("2","+12025550100","Cairo Lab",true,false,"answered","NORMAL_CLEARING",1797353100,98,92, settlement = "posted", cost = "0.600000 USD", gateway = "Lab B"),
            PhoneCall("3",null,null,false,false,"failed","CALL_REJECTED",1797353000,3,0))
        var ar by mutableStateOf(false)
        var mode by mutableIntStateOf(1)
        var days by mutableIntStateOf(0)
        val dial = mutableListOf<String>()
        ui.setContent {
            CompositionLocalProvider(Arabic provides ar,LocalLayoutDirection provides if(ar) LayoutDirection.Rtl else LayoutDirection.Ltr) {
                PhoneTheme(mode) {
                    Surface(Modifier.fillMaxSize()) {
                        Column(Modifier.padding(16.dp)) {
                            HistoryList(rows,listOf(Line("peer","110",if(ar)"مكتب القاهرة" else "Cairo desk")),
                                false,false,false,{},{},days,{days=it}) { n,external,_,privacy -> dial.add(n+":"+external+":"+privacy) }
                        }
                    }
                }
            }
        }
        for(language in listOf(false,true)) for(theme in 1..2) {
            ui.runOnIdle { ar=language;mode=theme }
            ui.waitForIdle()
            val path=File(InstrumentationRegistry.getInstrumentation().targetContext.cacheDir,
                "history-"+(if(ar)"ar" else "en")+"-"+mode+".png")
            path.outputStream().use { ui.onRoot().captureToImage().asAndroidBitmap().compress(Bitmap.CompressFormat.PNG,100,it) }
        }
        ui.runOnIdle { ar=false }
        ui.onNodeWithText("Cairo desk").performClick()
        ui.onAllNodesWithContentDescription("Details")[1].performClick()
        ui.onNodeWithText("Gateway used · Lab B").assertExists()
        ui.onNodeWithText("Final cost · \u20660.600000 USD\u2069").assertExists()
        ui.onNodeWithText("Request privacy").performScrollTo().performClick()
        assertEquals(listOf("110:false:false","+12025550100:true:true"),dial)
        ui.onNodeWithText("Missed",useUnmergedTree=true).performClick()
        ui.onNodeWithText("Cairo Lab").assertDoesNotExist()
        ui.onNodeWithText("Today").performClick()
        ui.runOnIdle { assertEquals(1, days) }
    }
}
