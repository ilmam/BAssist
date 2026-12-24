{{-- Journeys on their own: goal, journey map, screen flow and the steps. The screens themselves are in the Design pack. --}}
@if ($journeys !== [])
    @include('pages.projects.partials.journeys-pack', ['journeys' => $journeys, 'diagrams' => true, 'flow' => true])
@endif
