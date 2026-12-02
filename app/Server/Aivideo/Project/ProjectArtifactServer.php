<?php

declare(strict_types=1);

namespace App\Server\Aivideo\Project;

use App\Model\Aivideo\AiworkProjectArtifact;
use Hyperf\DbConnection\Db;

final class ProjectArtifactServer
{
    public function createRevision(
        int $projectId,
        int $uniacid,
        array $agent,
        string $artifactType,
        string $title,
        string $content,
        int $sourceEventId = 0,
        int $dispatchTaskId = 0,
        array $contentJson = [],
        array $assetIds = [],
        string $format = 'markdown'
    ): array {
        return Db::transaction(function () use (
            $projectId,
            $uniacid,
            $agent,
            $artifactType,
            $title,
            $content,
            $sourceEventId,
            $dispatchTaskId,
            $contentJson,
            $assetIds,
            $format
        ): array {
            $latest = AiworkProjectArtifact::where('project_id', $projectId)
                ->where('artifact_type', $artifactType)
                ->orderByDesc('version')
                ->lockForUpdate()
                ->first();
            $version = intval($latest['version'] ?? 0) + 1;
            $id = AiworkProjectArtifact::insertGetId([
                'project_id' => $projectId,
                'uniacid' => $uniacid,
                'agent_id' => intval($agent['id'] ?? 0),
                'role_key' => (string)($agent['role_key'] ?? ''),
                'artifact_type' => $artifactType,
                'version' => $version,
                'title' => mb_substr($title, 0, 120),
                'format' => mb_substr($format, 0, 16),
                'content_md' => $content,
                'content_json' => $contentJson === []
                    ? null
                    : (json_encode(
                        $contentJson,
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    ) ?: null),
                'asset_ids' => json_encode(
                    array_values(array_unique(array_map('intval', $assetIds))),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ) ?: '[]',
                'source_event_id' => $sourceEventId,
                'dispatch_task_id' => $dispatchTaskId,
                'parent_artifact_id' => intval($latest['id'] ?? 0),
                'status' => 'current',
            ]);
            return $this->serialize(
                AiworkProjectArtifact::where('id', intval($id))->firstOrFail()->toArray()
            );
        });
    }

    public function latest(int $projectId): array
    {
        $rows = AiworkProjectArtifact::where('project_id', $projectId)
            ->orderBy('artifact_type')
            ->orderByDesc('version')
            ->get()
            ->toArray();
        $latest = [];
        foreach ($rows as $row) {
            $type = (string)$row['artifact_type'];
            if (!isset($latest[$type])) {
                $latest[$type] = $this->serialize($row);
            }
        }
        return $latest;
    }

    public function serialize(array $row): array
    {
        return [
            'id' => intval($row['id'] ?? 0),
            'project_id' => intval($row['project_id'] ?? 0),
            'agent_id' => intval($row['agent_id'] ?? 0),
            'role_key' => (string)($row['role_key'] ?? ''),
            'artifact_type' => (string)($row['artifact_type'] ?? ''),
            'version' => intval($row['version'] ?? 1),
            'title' => (string)($row['title'] ?? ''),
            'format' => (string)($row['format'] ?? 'markdown'),
            'content_md' => (string)($row['content_md'] ?? ''),
            'content_json' => $this->decode($row['content_json'] ?? null, []),
            'asset_ids' => $this->decode($row['asset_ids'] ?? null, []),
            'source_event_id' => intval($row['source_event_id'] ?? 0),
            'dispatch_task_id' => intval($row['dispatch_task_id'] ?? 0),
            'parent_artifact_id' => intval($row['parent_artifact_id'] ?? 0),
            'status' => (string)($row['status'] ?? 'current'),
            'created_at' => (string)($row['created_at'] ?? ''),
        ];
    }

    private function decode(mixed $value, array $fallback): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || $value === '') {
            return $fallback;
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : $fallback;
    }
}
