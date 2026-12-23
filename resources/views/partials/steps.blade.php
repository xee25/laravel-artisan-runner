{{-- One line per seeder of a seed run; the page's script redraws the same markup as steps finish. --}}
<ol class="steps" id="steps">
    @foreach ($steps as $step)
        <li class="step is-{{ $step['status'] }}">
            <i class="bi {{ match ($step['status']) { 'succeeded' => 'bi-check-circle-fill', 'failed' => 'bi-x-octagon-fill', 'running' => 'bi-arrow-repeat', 'skipped' => 'bi-dash-circle', default => 'bi-circle' } }}" aria-hidden="true"></i>
            <span class="step-name">{{ $step['position'] }}. {{ $step['seeder_class'] }}</span>
            <span class="step-meta">{{ match ($step['status']) {
                'succeeded' => number_format($step['duration_ms'] / 1000, 2).'s',
                'failed' => $step['exit_code'] === null ? 'Did not finish' : 'Exit '.$step['exit_code'],
                'running' => 'Running…',
                'skipped' => 'Skipped',
                default => 'Waiting',
            } }}</span>
        </li>
    @endforeach
</ol>
