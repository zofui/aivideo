<?php

declare(strict_types=1);

namespace App\Server\Aivideo;

use App\Common\StatusCode;
use Hyperf\DbConnection\Db;
use Hyperf\Di\Annotation\Inject;

use App\Model\Aivideo\AiworkCanvas;
use App\Model\Aivideo\AiworkCanvasEdge;
use App\Model\Aivideo\AiworkCanvasNode;

use App\Server\Aivideo\ChatServer;

/**
 * AI 无限画布数据
 */
class CanvasServer
{
    #[Inject]
    protected WorkspaceServer $workspaceServer;

    #[Inject]
    protected ChatServer $chatServer;

    public function list(int|string $uniacid, int|string $adminid, array $data): array
    {
        $workspaceId = intval($data['workspace_id'] ?? 0);
        $query = AiworkCanvas::where('uniacid', intval($uniacid))
            ->where('adminid', intval($adminid));
        if ($workspaceId > 0) {
            $query->where('workspace_id', $workspaceId);
        }
        $list = $query
            ->orderBy('updated_at', 'desc')
            ->orderBy('id', 'desc')
            ->limit(200)
            ->get()
            ->map(static function (AiworkCanvas $canvas): array {
                $row = $canvas->toArray();
                return [
                    'id' => intval($row['id'] ?? 0),
                    'name' => (string) ($row['name'] ?? ''),
                    'workspace_id' => intval($row['workspace_id'] ?? 0),
                    'version' => max(1, intval($row['version'] ?? 1)),
                    'updated_at' => (string) ($row['updated_at'] ?? ''),
                ];
            })
            ->values()
            ->all();
        return [
            'list' => $list,
        ];
    }

    public function create(int|string $uniacid, int|string $adminid, array $data): array
    {

        $res = Db::transaction(function() use ($uniacid, $adminid, $data): array {

            $workspaceId = intval($data['workspace_id'] ?? 0);
            if ($workspaceId <= 0) {
                StatusCode::ERR('请选择画布保存空间');
            }

            $this->workspaceServer->get($uniacid, $workspaceId);
            $chatId = $this->chatServer->createChat(
                $uniacid,
                $adminid,
                $workspaceId,
                VideoParams::PRODUCT_TYPE_CANVAS,
                $this->canvasName($data)
            );
            if ($chatId <= 0) {
                StatusCode::ERR('创建对话失败');
            }
    
            $createdId = intval(AiworkCanvas::insertGetId([
                'uniacid' => intval($uniacid),
                'adminid' => intval($adminid),
                'workspace_id' => $workspaceId,
                'chat_id' => $chatId,
                'name' => $this->canvasName($data),
                'version' => 1,
                'viewport_x' => 0,
                'viewport_y' => 0,
                'zoom' => 0.78,
                'screen_width' => 0,
                'screen_height' => 0,
                'viewport_json' => $this->encodeJson(['x' => 0, 'y' => 0, 'zoom' => 0.78]),
                'updated_at' => date('Y-m-d H:i:s'),
            ]));
            if ($createdId <= 0) {
                StatusCode::ERR('创建画布失败');
            }
            $canvasModel = AiworkCanvas::where('id', $createdId)
                ->where('uniacid', intval($uniacid))
                ->where('adminid', intval($adminid))
                ->first();
            $canvas = $canvasModel ? $canvasModel->toArray() : [];
            if (empty($canvas['id'])) {
                StatusCode::ERR('创建画布失败');
            }
            return $canvas;
        });

        return [
            'canvas' => $this->serializeCanvas($res, intval($uniacid), intval($adminid)),
        ];
    }

    public function load(int|string $uniacid, int|string $adminid, array $data): array
    {
        $canvasId = intval($data['canvas_id'] ?? 0);
        $workspaceId = intval($data['workspace_id'] ?? 0);
        $canvasModel = null;
        if ($canvasId > 0) {
            $canvasModel = AiworkCanvas::where('uniacid', intval($uniacid))
                ->where('adminid', intval($adminid))
                ->where('id', $canvasId)
                ->first();
        }
        if (empty($canvasModel) && $workspaceId > 0) {
            $canvasModel = AiworkCanvas::where('uniacid', intval($uniacid))
                ->where('adminid', intval($adminid))
                ->where('workspace_id', $workspaceId)
                ->orderBy('updated_at', 'desc')
                ->orderBy('id', 'desc')
                ->first();
        }
        $canvas = $canvasModel ? $canvasModel->toArray() : [];
        if (empty($canvas['id'])) {
            return [
                'canvas' => null,
            ];
        }
        return [
            'canvas' => $this->serializeCanvas($canvas, intval($uniacid), intval($adminid)),
        ];
    }


    public function save(int|string $uniacid, int|string $adminid, array $data): array
    {
        $type = strtolower(trim((string) ($data['type'] ?? 'full')));
        return match ($type) {
            'full' => $this->saveFull($uniacid, $adminid, $data),
            'node' => $this->saveNodes($uniacid, $adminid, $data),
            'edge' => $this->saveEdges($uniacid, $adminid, $data),
            'viewport' => $this->saveViewport($uniacid, $adminid, $data),
            'meta' => $this->saveMeta($uniacid, $adminid, $data),
            default => throw new \RuntimeException('画布保存类型不正确'),
        };
    }

    private function saveFull(int|string $uniacid, int|string $adminid, array $data): array
    {
        $nodes = is_array($data['nodes'] ?? null) ? array_values($data['nodes']) : [];
        if (count($nodes) > 1000) {
            StatusCode::ERR('画布节点数量超过上限');
        }
        $edges = is_array($data['edges'] ?? null) ? array_values($data['edges']) : [];

        return Db::transaction(function () use ($uniacid, $adminid, $nodes, $edges, $data): array {
            [$canvas, $workspaceId] = $this->resolveCanvas($uniacid, $adminid, $data);
            $canvasId = intval($canvas['id']);
            $viewport = is_array($data['viewport'] ?? null) ? $data['viewport'] : [];
            $screenSize = is_array($data['screen_size'] ?? null) ? $data['screen_size'] : [];
            $this->touchCanvas($canvas, $uniacid, $adminid, [
                'workspace_id' => $workspaceId,
                'name' => $this->canvasName($data),
                'viewport_x' => (float) ($viewport['x'] ?? 0),
                'viewport_y' => (float) ($viewport['y'] ?? 0),
                'zoom' => (float) ($viewport['zoom'] ?? 1),
                'screen_width' => max(0, intval($screenSize['width'] ?? 0)),
                'screen_height' => max(0, intval($screenSize['height'] ?? 0)),
                'viewport_json' => $this->encodeJson($viewport),
            ]);

            $nodeIdByKey = $this->upsertNodes($uniacid, $adminid, $canvasId, $nodes);
            $existingNodeKeys = AiworkCanvasNode::where('canvas_id', $canvasId)
                ->where('uniacid', intval($uniacid))
                ->where('adminid', intval($adminid))
                ->pluck('node_key')
                ->all();
            $this->deleteNodeKeys(
                $uniacid,
                $adminid,
                $canvasId,
                array_values(array_diff($existingNodeKeys, array_keys($nodeIdByKey)))
            );

            AiworkCanvasEdge::where('canvas_id', $canvasId)
                ->where('uniacid', intval($uniacid))
                ->where('adminid', intval($adminid))
                ->delete();
            $this->upsertEdges($uniacid, $adminid, $canvasId, $edges);

            return $this->saveResult($uniacid, $adminid, $canvasId, 'full');
        });
    }

    private function saveNodes(int|string $uniacid, int|string $adminid, array $data): array
    {
        $nodes = is_array($data['nodes'] ?? null) ? array_values($data['nodes']) : [];
        $deletedIds = is_array($data['deleted_node_ids'] ?? null)
            ? array_values($data['deleted_node_ids'])
            : [];
        if (count($nodes) > 1000 || count($deletedIds) > 1000) {
            StatusCode::ERR('画布节点变更数量超过上限');
        }

        return Db::transaction(function () use ($uniacid, $adminid, $nodes, $deletedIds, $data): array {
            [$canvas] = $this->resolveCanvas($uniacid, $adminid, $data);
            $canvasId = intval($canvas['id']);
            $this->touchCanvas($canvas, $uniacid, $adminid);
            $this->deleteNodeKeys($uniacid, $adminid, $canvasId, $deletedIds);
            $this->upsertNodes($uniacid, $adminid, $canvasId, $nodes);
            return $this->saveResult($uniacid, $adminid, $canvasId, 'node');
        });
    }

    private function saveEdges(int|string $uniacid, int|string $adminid, array $data): array
    {
        $edges = is_array($data['edges'] ?? null) ? array_values($data['edges']) : [];
        $deletedIds = is_array($data['deleted_edge_ids'] ?? null)
            ? array_values($data['deleted_edge_ids'])
            : [];
        if (count($edges) > 3000 || count($deletedIds) > 3000) {
            StatusCode::ERR('画布连线变更数量超过上限');
        }

        return Db::transaction(function () use ($uniacid, $adminid, $edges, $deletedIds, $data): array {
            [$canvas] = $this->resolveCanvas($uniacid, $adminid, $data);
            $canvasId = intval($canvas['id']);
            $this->touchCanvas($canvas, $uniacid, $adminid);
            $edgeKeys = array_values(array_unique(array_filter(array_map(
                static fn ($id): string => trim((string) $id),
                $deletedIds
            ))));
            if ($edgeKeys !== []) {
                AiworkCanvasEdge::where('canvas_id', $canvasId)
                    ->where('uniacid', intval($uniacid))
                    ->whereIn('edge_key', $edgeKeys)
                    ->delete();
            }
            $this->upsertEdges($uniacid, $adminid, $canvasId, $edges);
            return $this->saveResult($uniacid, $adminid, $canvasId, 'edge');
        });
    }

    private function saveViewport(int|string $uniacid, int|string $adminid, array $data): array
    {
        return Db::transaction(function () use ($uniacid, $adminid, $data): array {
            [$canvas, $workspaceId] = $this->resolveCanvas($uniacid, $adminid, $data);
            $canvasId = intval($canvas['id']);
            $viewport = is_array($data['viewport'] ?? null) ? $data['viewport'] : [];
            $screenSize = is_array($data['screen_size'] ?? null) ? $data['screen_size'] : [];
            $this->touchCanvas($canvas, $uniacid, $adminid, [
                'workspace_id' => $workspaceId,
                'viewport_x' => (float) ($viewport['x'] ?? 0),
                'viewport_y' => (float) ($viewport['y'] ?? 0),
                'zoom' => (float) ($viewport['zoom'] ?? 1),
                'screen_width' => max(0, intval($screenSize['width'] ?? 0)),
                'screen_height' => max(0, intval($screenSize['height'] ?? 0)),
                'viewport_json' => $this->encodeJson($viewport),
            ]);
            return $this->saveResult($uniacid, $adminid, $canvasId, 'viewport');
        });
    }


    private function saveMeta(int|string $uniacid, int|string $adminid, array $data): array
    {
        return Db::transaction(function () use ($uniacid, $adminid, $data): array {
            [$canvas, $workspaceId] = $this->resolveCanvas($uniacid, $adminid, $data);
            $canvasId = intval($canvas['id']);
            $this->touchCanvas($canvas, $uniacid, $adminid, [
                'workspace_id' => $workspaceId,
                'name' => $this->canvasName($data),
            ]);
            $this->chatServer->updateChat($uniacid, $canvas['chat_id'], [
                'title' => $this->canvasName($data),
            ]);
            return $this->saveResult($uniacid, $adminid, $canvasId, 'meta');
        });
    }

    private function resolveCanvas(int|string $uniacid, int|string $adminid, array $data): array
    {
        $workspaceId = intval($data['workspace_id'] ?? 0);
        if ($workspaceId <= 0) {
            StatusCode::ERR('请选择画布保存空间');
        }
        $this->workspaceServer->get($uniacid, $workspaceId);

        $canvasId = intval($data['canvas_id'] ?? $data['id'] ?? 0);
        $canvas = [];
        if ($canvasId > 0) {
            $canvasModel = AiworkCanvas::where('id', $canvasId)
                ->where('uniacid', intval($uniacid))
                ->first();
            $canvas = $canvasModel ? $canvasModel->toArray() : [];
        }
        if (empty($canvas['id'])) {
            $canvasModel = AiworkCanvas::where('uniacid', intval($uniacid))
                ->where('workspace_id', $workspaceId)
                ->orderBy('updated_at', 'desc')
                ->orderBy('id', 'desc')
                ->first();
            $canvas = $canvasModel ? $canvasModel->toArray() : [];
        }

        if (!empty($canvas['id'])) {
            return [$canvas, $workspaceId];
        }

        $viewport = is_array($data['viewport'] ?? null) ? $data['viewport'] : [];
        $screenSize = is_array($data['screen_size'] ?? null) ? $data['screen_size'] : [];
        $createdId = intval(AiworkCanvas::insertGetId([
            'uniacid' => intval($uniacid),
            'adminid' => intval($adminid),
            'workspace_id' => $workspaceId,
            'name' => $this->canvasName($data),
            'version' => 1,
            'viewport_x' => (float) ($viewport['x'] ?? 0),
            'viewport_y' => (float) ($viewport['y'] ?? 0),
            'zoom' => (float) ($viewport['zoom'] ?? 1),
            'screen_width' => max(0, intval($screenSize['width'] ?? 0)),
            'screen_height' => max(0, intval($screenSize['height'] ?? 0)),
            'viewport_json' => $this->encodeJson($viewport),
            'updated_at' => date('Y-m-d H:i:s'),
        ]));
        if ($createdId <= 0) {
            StatusCode::ERR('画布保存失败');
        }
        $canvasModel = AiworkCanvas::where('id', $createdId)->first();
        $canvas = $canvasModel ? $canvasModel->toArray() : [];
        return [$canvas, $workspaceId];
    }


    private function touchCanvas(
        array $canvas,
        int|string $uniacid,
        int|string $adminid,
        array $updates = []
    ): void {
        $updates['version'] = max(1, intval($canvas['version'] ?? 1)) + 1;
        $updates['updated_at'] = date('Y-m-d H:i:s');
        AiworkCanvas::where('id', intval($canvas['id']))
            ->where('uniacid', intval($uniacid))
            ->update($updates);
    }

    private function upsertNodes(
        int|string $uniacid,
        int|string $adminid,
        int $canvasId,
        array $nodes
    ): array {
        $nodeIdByKey = [];
        foreach ($nodes as $node) {
            if (!is_array($node)) {
                continue;
            }
            $nodeKey = trim((string) ($node['id'] ?? ''));
            $nodeType = trim((string) ($node['type'] ?? $node['data']['kind'] ?? ''));
            if ($nodeKey === '' || $nodeType === '' || !is_array($node['data'] ?? null)) {
                continue;
            }
            $nodeData = $node['data'];
            unset($nodeData['taskIds']);
            unset($nodeData['composerSnapshot']);
            $position = is_array($node['position'] ?? null) ? $node['position'] : [];
            $recordModel = AiworkCanvasNode::where('canvas_id', $canvasId)
                ->where('node_key', $nodeKey)
                ->first();
            $record = $recordModel ? $recordModel->toArray() : [];
            $row = [
                'canvas_id' => $canvasId,
                'uniacid' => intval($uniacid),
                'adminid' => intval($adminid),
                'node_key' => $nodeKey,
                'node_type' => mb_substr($nodeType, 0, 32),
                'title' => mb_substr(trim((string) ($nodeData['title'] ?? '')), 0, 255),
                'node_data' => $this->encodeJson($nodeData),
                'position_x' => (float) ($position['x'] ?? 0),
                'position_y' => (float) ($position['y'] ?? 0),
                'status' => mb_substr((string) ($nodeData['status'] ?? 'idle'), 0, 16),
                'updated_at' => date('Y-m-d H:i:s'),
            ];
            if (!empty($record['id'])) {
                $nodeId = intval($record['id']);
                AiworkCanvasNode::where('id', $nodeId)
                    ->where('canvas_id', $canvasId)
                    ->update($row);
            } else {
                $nodeId = intval(AiworkCanvasNode::insertGetId($row));
            }
            if ($nodeId > 0) {
                $nodeIdByKey[$nodeKey] = $nodeId;
            }
        }
        return $nodeIdByKey;
    }

    private function deleteNodeKeys(
        int|string $uniacid,
        int|string $adminid,
        int $canvasId,
        array $nodeKeys
    ): void {
        $nodeKeys = array_values(array_unique(array_filter(array_map(
            static fn ($key): string => trim((string) $key),
            $nodeKeys
        ))));
        if ($nodeKeys === []) {
            return;
        }
        $recordIds = AiworkCanvasNode::where('canvas_id', $canvasId)
            ->where('uniacid', intval($uniacid))
            ->whereIn('node_key', $nodeKeys)
            ->pluck('id')
            ->map(static fn ($id): int => intval($id))
            ->all();
        if ($recordIds === []) {
            return;
        }
        AiworkCanvasEdge::where('canvas_id', $canvasId)
            ->where('uniacid', intval($uniacid))
            ->where(function ($query) use ($recordIds): void {
                $query->whereIn('node_id', $recordIds)
                    ->orWhereIn('parent_node_id', $recordIds);
            })
            ->delete();
        AiworkCanvasNode::where('canvas_id', $canvasId)
            ->where('uniacid', intval($uniacid))
            ->whereIn('id', $recordIds)
            ->delete();
    }


    private function upsertEdges(
        int|string $uniacid,
        int|string $adminid,
        int $canvasId,
        array $edges
    ): void {
        if ($edges === []) {
            return;
        }
        $nodeKeys = [];
        foreach ($edges as $edge) {
            if (!is_array($edge)) {
                continue;
            }
            $source = trim((string) ($edge['source'] ?? ''));
            $target = trim((string) ($edge['target'] ?? ''));
            if ($source !== '') {
                $nodeKeys[] = $source;
            }
            if ($target !== '') {
                $nodeKeys[] = $target;
            }
        }
        $nodeIdByKey = [];
        $nodeRows = AiworkCanvasNode::where('canvas_id', $canvasId)
            ->where('uniacid', intval($uniacid))
            ->whereIn('node_key', array_values(array_unique($nodeKeys)))
            ->get(['id', 'node_key']);
        foreach ($nodeRows as $nodeRow) {
            $row = $nodeRow->toArray();
            $nodeIdByKey[(string) ($row['node_key'] ?? '')] = intval($row['id'] ?? 0);
        }

        foreach ($edges as $index => $edge) {
            if (!is_array($edge)) {
                continue;
            }
            $edgeKey = mb_substr(trim((string) ($edge['id'] ?? '')), 0, 160);
            $parentNodeKey = trim((string) ($edge['source'] ?? ''));
            $nodeKey = trim((string) ($edge['target'] ?? ''));
            $parentNodeId = intval($nodeIdByKey[$parentNodeKey] ?? 0);
            $nodeId = intval($nodeIdByKey[$nodeKey] ?? 0);
            if ($edgeKey === '' || $parentNodeId <= 0 || $nodeId <= 0) {
                continue;
            }
            $recordModel = AiworkCanvasEdge::where('canvas_id', $canvasId)
                ->where('uniacid', intval($uniacid))
                ->where('edge_key', $edgeKey)
                ->first();
            $record = $recordModel ? $recordModel->toArray() : [];
            if (empty($record['id'])) {
                $recordModel = AiworkCanvasEdge::where('canvas_id', $canvasId)
                    ->where('uniacid', intval($uniacid))
                    ->where('parent_node_id', $parentNodeId)
                    ->where('node_id', $nodeId)
                    ->first();
                $record = $recordModel ? $recordModel->toArray() : [];
            }
            $row = [
                'canvas_id' => $canvasId,
                'uniacid' => intval($uniacid),
                'adminid' => intval($adminid),
                'edge_key' => $edgeKey,
                'node_id' => $nodeId,
                'parent_node_id' => $parentNodeId,
                'source_handle' => mb_substr((string) ($edge['sourceHandle'] ?? ''), 0, 64),
                'target_handle' => mb_substr((string) ($edge['targetHandle'] ?? ''), 0, 64),
                'sort_order' => intval($edge['sort_order'] ?? $index),
                'updated_at' => date('Y-m-d H:i:s'),
            ];
            if (!empty($record['id'])) {
                AiworkCanvasEdge::where('id', intval($record['id']))
                    ->where('canvas_id', $canvasId)
                    ->update($row);
            } else {
                AiworkCanvasEdge::insert($row);
            }
        }
    }

    private function saveResult(
        int|string $uniacid,
        int|string $adminid,
        int $canvasId,
        string $type
    ): array {
        $canvasModel = AiworkCanvas::where('id', $canvasId)
            ->where('uniacid', intval($uniacid))
            ->first();
        $canvas = $canvasModel ? $canvasModel->toArray() : [];
        if (empty($canvas['id'])) {
            StatusCode::ERR('画布保存失败');
        }
        return [
            'canvas_id' => intval($canvas['id']),
            'type' => $type,
            'version' => max(1, intval($canvas['version'] ?? 1)),
            'updated_at' => (string) ($canvas['updated_at'] ?? ''),
        ];
    }

    private function canvasName(array $data): string
    {
        $name = mb_substr(trim((string) ($data['name'] ?? '')), 0, 100);
        return $name === '' ? '未命名画布' : $name;
    }

    private function serializeCanvas(array $canvas, int $uniacid, int $adminid): array
    {
        
        $rows = AiworkCanvasNode::where('canvas_id', intval($canvas['id']))
            ->where('uniacid', $uniacid)
            ->orderBy('id', 'asc')
            ->get()->toArray();
        $nodes = [];
        $nodeKeyById = [];
        foreach ($rows as $row) {
            $record = $row;
            $data = $this->decodeJson((string) ($record['node_data'] ?? ''));
            unset($data['taskIds']);
            unset($data['composerSnapshot']);
            $data['recordId'] = intval($record['id']);
            $nodeKey = (string) ($record['node_key'] ?? '');
            $nodeKeyById[intval($record['id'])] = $nodeKey;
            $nodes[] = [
                'id' => $nodeKey,
                'type' => (string) ($record['node_type'] ?? ''),
                'position' => [
                    'x' => (float) ($record['position_x'] ?? 0),
                    'y' => (float) ($record['position_y'] ?? 0),
                ],
                'data' => $data,
            ];
        }
        $edgeRows = AiworkCanvasEdge::where('canvas_id', intval($canvas['id']))
            ->where('uniacid', $uniacid)
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->get();
        $edges = [];
        foreach ($edgeRows as $edgeRow) {
            $edge = $edgeRow->toArray();
            $source = $nodeKeyById[intval($edge['parent_node_id'] ?? 0)] ?? '';
            $target = $nodeKeyById[intval($edge['node_id'] ?? 0)] ?? '';
            if ($source === '' || $target === '') {
                continue;
            }
            $edges[] = [
                'id' => (string) ($edge['edge_key'] ?? '') ?: 'edge-'.$source.'-'.$target,
                'source' => $source,
                'target' => $target,
                'sourceHandle' => (string) ($edge['source_handle'] ?? ''),
                'targetHandle' => (string) ($edge['target_handle'] ?? ''),
                'type' => 'default',
                'animated' => false,
                'style' => ['stroke' => '#526172', 'strokeWidth' => 1.05],
            ];
        }

        $storedViewport = $this->decodeJson((string) ($canvas['viewport_json'] ?? ''));
        $viewport = [
            'x' => (float) ($canvas['viewport_x'] ?? $storedViewport['x'] ?? 0),
            'y' => (float) ($canvas['viewport_y'] ?? $storedViewport['y'] ?? 0),
            'zoom' => (float) ($canvas['zoom'] ?? $storedViewport['zoom'] ?? 1),
        ];

        return [
            'id' => intval($canvas['id']),
            'version' => max(1, intval($canvas['version'] ?? 1)),
            'chat_id' => intval($canvas['chat_id'] ?? 0),
            'name' => (string) ($canvas['name'] ?? ''),
            'workspace_id' => intval($canvas['workspace_id'] ?? 0),
            'viewport' => $viewport,
            'screen_size' => [
                'width' => intval($canvas['screen_width'] ?? 0),
                'height' => intval($canvas['screen_height'] ?? 0),
            ],
            'edges' => $edges,
            'nodes' => $nodes,
            'updated_at' => (string) ($canvas['updated_at'] ?? ''),
        ];
    }

    private function encodeJson(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    private function decodeJson(string $value): array
    {
        if ($value === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }
}
