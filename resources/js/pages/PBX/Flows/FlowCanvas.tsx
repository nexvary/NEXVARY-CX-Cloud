import { useRef, useState } from 'react';
import type { KeyboardEvent, PointerEvent } from 'react';
import { useTranslation } from 'react-i18next';

export type FlowNodeType = 'trigger' | 'hangup' | 'extension' | 'voicemail' | 'announcement' | 'fax' | 'ivr' | 'ring_group' | 'queue' | 'schedule';
export type FlowEdge = 'next' | 'otherwise';
export interface FlowNode { id: string; type: FlowNodeType; next?: string; otherwise?: string; resource?: string; x?: number; y?: number }
export interface FlowGraph { version: 1; start: string; nodes: FlowNode[] }
type Point = { x: number; y: number };
type Connection = { node: string; edge: FlowEdge; position: Point };

const NODE_WIDTH = 154;
const NODE_HEIGHT = 68;
const clamp = (position: number) => Math.max(0, Math.min(2000, Math.round(position)));

export function positionOf(node: FlowNode, index: number): Point {
  return { x: node.x ?? 32 + index % 4 * 198, y: node.y ?? 36 + Math.floor(index / 4) * 112 };
}

export function portsOf(node: FlowNode): FlowEdge[] {
  if (node.type === 'schedule') return ['next', 'otherwise'];
  return node.type === 'trigger' || node.type === 'announcement' ? ['next'] : [];
}

export default function FlowCanvas({ disabled, nodes, selected, labels, onSelect, onMove, onConnect }: {
  disabled: boolean;
  nodes: FlowNode[];
  selected: string;
  labels: Record<string, string>;
  onSelect: (id: string) => void;
  onMove: (id: string, point: Point) => void;
  onConnect: (id: string, edge: FlowEdge, destination: string) => void;
}) {
  const { t } = useTranslation();
  const stage = useRef<HTMLDivElement>(null);
  const drag = useRef<{ node: string; pointer: Point; start: Point } | null>(null);
  const [connecting, setConnecting] = useState<Connection | null>(null);
  const positions = Object.fromEntries(nodes.map((node, index) => [node.id, positionOf(node, index)]));
  const width = Math.max(660, ...Object.values(positions).map(point => point.x + NODE_WIDTH + 72));
  const height = Math.max(320, ...Object.values(positions).map(point => point.y + NODE_HEIGHT + 72));
  const handlePoint = (node: string, edge: FlowEdge) => ({
    x: positions[node].x + NODE_WIDTH, y: positions[node].y + (edge === 'next' ? 20 : 48),
  });
  const path = (from: Point, to: Point) => {
    const bend = Math.max(34, Math.abs(to.x - from.x) / 2);
    return `M ${from.x} ${from.y} C ${from.x + bend} ${from.y}, ${to.x - bend} ${to.y}, ${to.x} ${to.y}`;
  };
  const pointer = (event: PointerEvent): Point => {
    const box = stage.current?.getBoundingClientRect();
    return { x: event.clientX - (box?.left ?? 0), y: event.clientY - (box?.top ?? 0) };
  };

  function nodeKey(event: KeyboardEvent, id: string) {
    const offsets: Record<string, Point> = {
      ArrowLeft: { x: -12, y: 0 }, ArrowRight: { x: 12, y: 0 },
      ArrowUp: { x: 0, y: -12 }, ArrowDown: { x: 0, y: 12 },
    };
    const offset = offsets[event.key];
    if (!offset) return;
    event.preventDefault();
    const before = positions[id];
    onMove(id, { x: clamp(before.x + offset.x), y: clamp(before.y + offset.y) });
  }

  return (
    <div className="overflow-auto rounded-xl border border-nx bg-nx-surface" tabIndex={0} aria-label={t('pbx_flow.workspace')}>
      <div ref={stage} dir="ltr" className="relative min-w-full" style={{
        width, height, backgroundImage: 'radial-gradient(var(--nx-border-active) 0.8px, transparent 0.8px)', backgroundSize: '20px 20px',
      }}>
        <svg aria-hidden className="pointer-events-none absolute inset-0" viewBox={`0 0 ${width} ${height}`} width={width} height={height}>
          {nodes.flatMap(node => portsOf(node).map(edge => {
            const target = node[edge];
            if (!target || !Object.hasOwn(positions, target)) return null;
            const destination = positions[target];
            if (!destination) return null;
            return <path key={`${node.id}-${edge}`} d={path(handlePoint(node.id, edge), { x: destination.x, y: destination.y + NODE_HEIGHT / 2 })}
              className={edge === 'otherwise' ? 'stroke-amber-500' : 'stroke-blue-500'} strokeWidth="2.2"
              strokeDasharray={edge === 'otherwise' ? '6 4' : undefined} fill="none" />;
          }))}
          {connecting && <path d={path(handlePoint(connecting.node, connecting.edge), connecting.position)} className="stroke-blue-400"
            strokeWidth="2" strokeDasharray="4 4" fill="none" />}
        </svg>
        {nodes.map(node => {
          const point = positions[node.id];
          return (
            <div key={node.id} data-workflow-node={node.id} className="absolute" style={{ left: point.x, top: point.y, width: NODE_WIDTH, height: NODE_HEIGHT }}>
              <button type="button" disabled={disabled} aria-pressed={selected === node.id} aria-label={`${t(`pbx_flow.node_${node.type}`)} ${node.id}`}
                className={`nx-card flex h-full w-full touch-none cursor-grab flex-col justify-center gap-1 px-3 text-start active:cursor-grabbing ${selected === node.id ? 'ring-2 ring-blue-500' : ''}`}
                onClick={() => onSelect(node.id)} onKeyDown={event => nodeKey(event, node.id)}
                onPointerDown={event => {
                  if (event.button !== 0) return;
                  onSelect(node.id);
                  event.currentTarget.setPointerCapture(event.pointerId);
                  drag.current = { node: node.id, pointer: pointer(event), start: point };
                }} onPointerMove={event => {
                  const origin = drag.current;
                  if (origin?.node !== node.id) return;
                  const current = pointer(event);
                  onMove(node.id, { x: clamp(origin.start.x + current.x - origin.pointer.x), y: clamp(origin.start.y + current.y - origin.pointer.y) });
                }} onPointerUp={() => { drag.current = null; }} onPointerCancel={() => { drag.current = null; }}>
                <span dir="auto" className="break-words text-sm font-semibold">{t(`pbx_flow.node_${node.type}`)}</span>
                <span dir="auto" className="max-w-full truncate text-xs text-nx-secondary">{labels[node.resource ?? ''] ?? node.id}</span>
              </button>
              {portsOf(node).map(edge => (
                <button key={edge} type="button" disabled={disabled} aria-label={t('pbx_flow.connection_handle', { node: node.id, branch: t(`pbx_flow.edge_${edge}`) })}
                  className={`absolute -end-1.5 h-3.5 w-3.5 touch-none rounded-full border-2 border-white ${edge === 'otherwise' ? 'bg-amber-500' : 'bg-blue-600'}`}
                  style={{ top: edge === 'otherwise' ? 41 : 13 }} onClick={() => onSelect(node.id)}
                  onPointerDown={event => {
                    if (event.button !== 0) return;
                    event.currentTarget.setPointerCapture(event.pointerId);
                    setConnecting({ node: node.id, edge, position: pointer(event) });
                  }} onPointerMove={event => {
                    if (event.currentTarget.hasPointerCapture(event.pointerId)) setConnecting({ node: node.id, edge, position: pointer(event) });
                  }} onPointerUp={event => {
                    const over = document.elementFromPoint(event.clientX, event.clientY)?.closest<HTMLElement>('[data-workflow-node]');
                    const destination = over?.dataset.workflowNode;
                    if (destination && destination !== node.id) onConnect(node.id, edge, destination);
                    setConnecting(null);
                  }} onPointerCancel={() => setConnecting(null)} />
              ))}
            </div>
          );
        })}
      </div>
    </div>
  );
}
