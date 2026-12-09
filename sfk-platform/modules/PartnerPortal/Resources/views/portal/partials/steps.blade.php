{{-- 注文状況 as steps (OrderStage): done steps filled, the current one ringed. $compact: the list's small bar. --}}
@php /** @var \Modules\PartnerPortal\Domain\OrderStage $stage */ @endphp
<ol @class(['pp-steps', 'is-compact' => $compact ?? false]) aria-label="注文状況: {{ $stage->label() }}">
    @foreach (\Modules\PartnerPortal\Domain\OrderStage::steps() as $step)
        <li @class(['is-done' => $step->step() <= $stage->step(), 'is-current' => $step === $stage])>
            <i aria-hidden="true"></i>
            <span>{{ $step->label() }}</span>
        </li>
    @endforeach
</ol>
