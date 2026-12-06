<?php

namespace App\Services\SpineCheckout;

use App\Models\Project;
use App\Services\CommentService;
use App\Support\AssumptionStatus;
use App\Support\EntityAccess;

/**
 * open-items.md: what is still unsettled. Comment threads that are not closed, and open
 * assumptions. It is the one volatile file: comments change daily, so every other file stays
 * byte-stable. The build gate still checks comments live over MCP.
 */
final class OpenItemsRenderer implements SpineFileRenderer
{
    /** Longest message or reply shown, in characters. */
    protected const CLIP = 400;

    public function __construct(protected CommentService $comments)
    {
    }

    public function render(array $pack, Project $project): array
    {
        $codes = [];
        $threads = [];
        $user = auth()->user();
        foreach ($this->comments->listThreads($project, null, 'active') as $thread) {
            $data = $this->comments->threadToArray($thread);
            $on = $data['on'];
            // A thread on a record the user may not view is not listed.
            if ($user !== null && ! EntityAccess::can($user, $on['entity'], EntityAccess::VIEW)) {
                continue;
            }
            $codes[] = $on['code'] ?? $on['entity'].' #'.$on['id'];

            $latest = $data['replies'] === [] ? null : $data['replies'][array_key_last($data['replies'])];
            $threads[] = SpineMarkdown::record(
                SpineMarkdown::ref($on['code'] ?? null, (int) $on['id'], (string) ($on['title'] ?? $on['entity'])),
                ($on['code'] ?? null) !== null ? (string) ($on['title'] ?? '') : '',
                [
                    'thread' => $data['id'],
                    'status' => $data['status'],
                    'on' => $on['entity'],
                    'waiting for' => $data['waiting_for'],
                    'asked by' => $data['author'],
                    'message' => $this->clip($data['body']),
                    'latest reply' => $latest === null ? null : $this->clip($latest['body']),
                    'replies' => count($data['replies']) ?: null,
                ]
            );
        }

        $assumptions = [];
        foreach ($pack['assumptions'] ?? [] as $assumption) {
            if ($assumption->status !== AssumptionStatus::OPEN) {
                continue;
            }
            $assumptions[] = SpineMarkdown::record(
                SpineMarkdown::ref(null, (int) $assumption->id, (string) $assumption->title),
                '',
                ['source' => $assumption->source, 'description' => $this->clip((string) $assumption->description)]
            );
        }

        $document = SpineMarkdown::document(array_values(array_unique($codes)), [
            SpineMarkdown::section('Open threads', $threads),
            SpineMarkdown::section('Open assumptions', $assumptions),
        ]);

        return $document === null ? [] : ['open-items.md' => $document];
    }

    protected function clip(?string $text): string
    {
        return mb_strimwidth(SpineMarkdown::oneLine($text), 0, self::CLIP, '...');
    }
}
