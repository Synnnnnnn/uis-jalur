{{-- Under the Simulate group in the sidebar: switch demo mode on or off from any admin page. --}}
@php($demoOn = \App\Support\DemoDataset::active())
<form method="POST" action="{{ route('simulation.demo-mode') }}" class="uis-demo-mode">
    @csrf
    <button type="submit" class="uis-demo-mode-btn" aria-pressed="{{ $demoOn ? 'true' : 'false' }}">
        <span @class(['uis-demo-mode-dot', 'is-on' => $demoOn])></span>
        <span>Mod demo: {{ $demoOn ? 'Hidup' : 'Mati' }}</span>
    </button>
</form>
