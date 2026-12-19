package com.nexvary.cx.ui.server

import androidx.annotation.StringRes
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.gestures.detectDragGestures
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.getValue
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.PathEffect
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.LocalLayoutDirection
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.LayoutDirection
import androidx.compose.ui.unit.dp
import com.nexvary.cx.R
import com.nexvary.cx.data.MobileFlowGraph
import com.nexvary.cx.data.MobileFlowNode
import kotlin.math.abs
import kotlin.math.roundToInt

private const val Scale = 0.65f
private val NodeWidth = 108.dp
private val NodeHeight = 57.dp

internal fun nodeCoordinates(node: MobileFlowNode, index: Int) = Offset(
    node.x?.toFloat() ?: 18f + index % 4 * 192f,
    node.y?.toFloat() ?: 20f + index / 4 * 126f,
)

@StringRes
internal fun flowNodeLabel(type: String): Int = when (type) {
    "trigger" -> R.string.call_flow_trigger
    "extension" -> R.string.call_flow_extension
    "voicemail" -> R.string.call_flow_voicemail
    "announcement" -> R.string.call_flow_announcement
    "fax" -> R.string.call_flow_fax
    "ivr" -> R.string.call_flow_ivr
    "ring_group" -> R.string.call_flow_ring_group
    "queue" -> R.string.call_flow_queue
    "schedule" -> R.string.call_flow_schedule
    "hangup" -> R.string.call_flow_hangup
    else -> R.string.call_flow_unknown
}

@Composable
internal fun CallFlowCanvas(
    graph: MobileFlowGraph,
    selected: String?,
    enabled: Boolean,
    onSelect: (String) -> Unit,
    onMove: (String, Int, Int) -> Unit,
) {
    val locations = graph.nodes.mapIndexed { index, node -> node.id to nodeCoordinates(node, index) }.toMap()
    val activeColor = MaterialTheme.colorScheme.primary
    val fallbackColor = MaterialTheme.colorScheme.tertiary
    val dash = PathEffect.dashPathEffect(floatArrayOf(10f, 7f))
    val move by rememberUpdatedState(onMove)
    val select by rememberUpdatedState(onSelect)
    CompositionLocalProvider(LocalLayoutDirection provides LayoutDirection.Ltr) {
        BoxWithConstraints(Modifier.fillMaxWidth().height(232.dp)) {
            val canvasWidth = ((locations.values.maxOfOrNull { it.x } ?: 0f) * Scale + 130f).dp.coerceAtLeast(maxWidth)
            val canvasHeight = ((locations.values.maxOfOrNull { it.y } ?: 0f) * Scale + 82f).dp.coerceAtLeast(maxHeight)
            Box(Modifier.horizontalScroll(rememberScrollState()).verticalScroll(rememberScrollState()).size(canvasWidth, canvasHeight)) {
                Canvas(Modifier.matchParentSize()) {
                    val linkStroke = 2.dp.toPx()
                    graph.nodes.forEach { node ->
                        val origin = locations.getValue(node.id)
                        listOf(node.next to false, node.otherwise to true).forEach edge@ { (destination, fallback) ->
                            val target = destination?.let(locations::get) ?: return@edge
                            val fromX = (origin.x * Scale).dp.toPx() + NodeWidth.toPx()
                            val fromY = (origin.y * Scale).dp.toPx() + NodeHeight.toPx() * if (fallback) 0.72f else 0.28f
                            val toX = (target.x * Scale).dp.toPx()
                            val toY = (target.y * Scale).dp.toPx() + NodeHeight.toPx() / 2f
                            val bend = (abs(toX - fromX) / 2).coerceAtLeast(18.dp.toPx())
                            val path = Path().apply {
                                moveTo(fromX, fromY)
                                cubicTo(fromX + bend, fromY, toX - bend, toY, toX, toY)
                            }
                            drawPath(path, if (fallback) fallbackColor else activeColor,
                                style = Stroke(linkStroke, pathEffect = if (fallback) dash else null))
                        }
                    }
                }
                graph.nodes.forEach { node ->
                    val position = locations.getValue(node.id)
                    val latest by rememberUpdatedState(position)
                    Card(
                        onClick = { select(node.id) },
                        enabled = enabled,
                        colors = CardDefaults.cardColors(containerColor = if (node.id == selected) {
                            MaterialTheme.colorScheme.primaryContainer
                        } else MaterialTheme.colorScheme.surfaceVariant),
                        modifier = Modifier.offset(x = (position.x * Scale).dp, y = (position.y * Scale).dp)
                            .size(NodeWidth, NodeHeight).pointerInput(node.id, enabled) {
                                if (!enabled) return@pointerInput
                                var drag = Offset.Zero
                                detectDragGestures(onDragStart = {
                                    drag = latest
                                    select(node.id)
                                }) { change, distance ->
                                    change.consume()
                                    drag += distance / (density * Scale)
                                    move(node.id, drag.x.roundToInt().coerceIn(0, 2000), drag.y.roundToInt().coerceIn(0, 2000))
                                }
                            },
                    ) {
                        Column(Modifier.padding(horizontal = 8.dp, vertical = 5.dp)) {
                            Text(stringResource(flowNodeLabel(node.type)), maxLines = 1, overflow = TextOverflow.Ellipsis)
                            Text(node.id, style = MaterialTheme.typography.labelSmall, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        }
                    }
                }
            }
    }
}
}
