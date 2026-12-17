package com.nexvary.cx

import com.nexvary.cx.data.*
import com.nexvary.cx.data.model.ServerCapabilities
import kotlinx.serialization.decodeFromString
import kotlinx.serialization.encodeToString
import kotlinx.serialization.json.Json
import org.junit.Assert.*
import org.junit.Test

class QueueContractTest {
    private val json = Json { ignoreUnknownKeys = true }

    @Test fun requiresExplicitGrant() {
        assertFalse(json.decodeFromString<ServerCapabilities>("{}").queuesManagement)
        assertFalse(json.decodeFromString<ServerCapabilities>("""{"voicemail_management":true}""").queuesManagement)
        assertTrue(json.decodeFromString<ServerCapabilities>("""{"queues_management":true}""").queuesManagement)
    }

    @Test fun keepsMembershipSeparateFromAvailability() {
        val data = json.decodeFromString<QueueDirectory>("""{
          "queues":{"current_page":1,"last_page":2,"data":[{"id":"q","name":"الدعم","extension":null,
          "managed":true,"members":[{"id":"a","available":false}]}]},
          "agents":{"last_page":1,"data":[{"id":"a","name":"A","enabled":true}]}
        }""")
        assertEquals(2, data.queues.last)
        val member = data.queues.data.single().members.single()
        assertEquals(data.agents.data.single().id, member.id)
        assertFalse(member.available)
        assertEquals("""{"available":true}""", json.encodeToString(QueueLogin(true)))
        assertEquals("""{"assigned":false}""", json.encodeToString(QueueAssignment(false)))
    }

    @Test fun preservesPauseState() {
        val member = json.decodeFromString<QueueMember>("""{"id":"a","available":false,"state":"break"}""")
        assertEquals("break", member.state)
        assertEquals("""{"available":false,"state":"busy"}""", json.encodeToString(QueueLogin(false, "busy")))
    }

    @Test fun distinguishesMissingSnapshotFromEmptyQueue() {
        assertTrue(runCatching { json.decodeFromString<QueueStats>("{}") }.isFailure)
        assertEquals(QueueStats(0, 0, 0),
            json.decodeFromString<QueueStats>("""{"active":0,"waiting":0,"longest_seconds":0}"""))
    }
}
