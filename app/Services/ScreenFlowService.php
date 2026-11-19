<?php

namespace App\Services;

use App\Models\Journey;
use App\Models\JourneyStep;
use App\Models\Screen;
use App\Models\ScreenElement;
use Illuminate\Support\Collection;

/**
 * Screen flow as data (docs/screen-flow.md). The click lives on the element
 * (screen_elements.target_screen_id); a journey is an ordered list of steps that each point at
 * a screen. Everything here is derived: Mermaid text, "reached from / leads to", and the
 * checks that a journey agrees with the designs. Nothing about the flow is stored as text.
 */
class ScreenFlowService
{
    /** A journey task needs a score; BAssist has no satisfaction data, so every step gets the neutral one. */
    private const NEUTRAL_SCORE = 3;

    private const DEFAULT_PHASE = 'Steps';

    /**
     * Mermaid journey: "Name: score". The actor is left out of the text on purpose: Mermaid pins its
     * actor legend to the left of the chart, which costs width. The pages show the actor under the chart.
     */
    public function journeyMermaid(Journey $journey): string
    {
        $journey->loadMissing('steps.screen');

        $lines = ['journey', '  title '.$this->plain($journey->title)];
        $phase = null;

        foreach ($journey->steps as $step) {
            $name = $this->plain($step->phase ?? '') ?: self::DEFAULT_PHASE;

            if ($name !== $phase) {
                $lines[] = '  section '.$name;
                $phase = $name;
            }

            $lines[] = '    '.$this->plain((string) $step->screen?->title).': '.self::NEUTRAL_SCORE;
        }

        return implode("\n", $lines);
    }

    /**
     * The screens as boxes and the clicks as arrows. A popup or panel is drawn as a pill.
     *
     * @param  Collection<int, Screen>  $screens
     */
    public function flowchartMermaid(Collection $screens): string
    {
        $screens->loadMissing('screenElements');
        $ids = $screens->pluck('id')->all();
        $lines = ['flowchart LR'];

        foreach ($screens as $screen) {
            $label = $this->quoted((string) $screen->title);
            $lines[] = $this->isOverlay($screen)
                ? '  S'.$screen->id.'(["'.$label.'"])'
                : '  S'.$screen->id.'["'.$label.'"]';
        }

        $seen = [];

        foreach ($screens as $screen) {
            foreach ($screen->screenElements as $element) {
                $target = $element->target_screen_id;

                if ($target === null || ! in_array($target, $ids, true)) {
                    continue;
                }

                $label = $this->edgeLabel($element);
                $key = $screen->id.'>'.$target.'>'.$label;

                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
                $lines[] = '  S'.$screen->id.' -->|"'.$label.'"| S'.$target;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Where a journey disagrees with the designs. Each entry is one sentence a person can act on.
     *
     * @return list<string>
     */
    public function journeyIssues(Journey $journey): array
    {
        $journey->loadMissing('steps.screen', 'steps.viaElement');
        $issues = [];
        $previous = null;

        foreach ($journey->steps as $index => $step) {
            if ($previous !== null) {
                array_push($issues, ...$this->stepIssues($index + 1, $previous, $step));
            }

            $previous = $step;
        }

        return $issues;
    }

    /**
     * Clicks that lead out of a screen.
     *
     * @return Collection<int, ScreenElement>
     */
    public function leadsTo(Screen $screen): Collection
    {
        return $screen->screenElements()
            ->whereNotNull('target_screen_id')
            ->with('targetScreen')
            ->get();
    }

    /**
     * Clicks, anywhere in the project, that lead into a screen.
     *
     * @return Collection<int, ScreenElement>
     */
    public function reachedFrom(Screen $screen): Collection
    {
        return ScreenElement::query()
            ->where('target_screen_id', $screen->id)
            ->with('screen')
            ->get();
    }

    /**
     * The journeys that pass through a screen, with the step number in each.
     *
     * @return Collection<int, array{journey: Journey, number: int}>
     */
    public function journeysThrough(Screen $screen): Collection
    {
        return JourneyStep::query()
            ->where('screen_id', $screen->id)
            ->with('journey.steps')
            ->get()
            ->filter(fn (JourneyStep $step) => $step->journey !== null)
            ->map(fn (JourneyStep $step) => [
                'journey' => $step->journey,
                'number' => $step->journey->steps->search(fn (JourneyStep $s) => $s->id === $step->id) + 1,
            ])
            ->values();
    }

    /** @return list<string> */
    private function stepIssues(int $number, JourneyStep $previous, JourneyStep $step): array
    {
        $from = (string) $previous->screen?->title;
        $to = (string) $step->screen?->title;
        $via = $step->viaElement;

        if ($via === null) {
            $leads = ScreenElement::query()
                ->where('screen_id', $previous->screen_id)
                ->where('target_screen_id', $step->screen_id)
                ->exists();

            return $leads ? [] : ["Step {$number}: nothing on “{$from}” leads to “{$to}”."];
        }

        if ((int) $via->screen_id !== (int) $previous->screen_id) {
            return ["Step {$number}: the click “{$via->label}” is not on “{$from}”."];
        }

        if ($via->target_screen_id === null) {
            return ["Step {$number}: the click “{$via->label}” has no target screen."];
        }

        if ((int) $via->target_screen_id !== (int) $step->screen_id) {
            $actual = (string) $via->targetScreen?->title;

            return ["Step {$number}: the click “{$via->label}” leads to “{$actual}”, not “{$to}”."];
        }

        return [];
    }

    private function edgeLabel(ScreenElement $element): string
    {
        $label = $this->plain((string) $element->label);
        $label = mb_strlen($label) > 40 ? mb_substr($label, 0, 39).'…' : $label;

        if ($element->target_condition) {
            $label .= ' ['.$this->plain((string) $element->target_condition).']';
        }

        return str_replace('"', "'", $label);
    }

    private function isOverlay(Screen $screen): bool
    {
        return (bool) preg_match('/\((popup|panel)\)/i', (string) $screen->title);
    }

    private function quoted(string $text): string
    {
        return str_replace('"', "'", trim($text));
    }

    /** Mermaid journeys split on ":" and ",", so labels are plain words. */
    private function plain(string $text): string
    {
        $text = preg_replace('/[:;,#"]+/', ' ', $text) ?? '';

        return trim(preg_replace('/\s+/', ' ', $text) ?? '');
    }
}
