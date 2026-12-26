@if(!empty($returnStatuses))
    <div class="order-return-statuses">
        @foreach($returnStatuses as $returnStatus)
            <span class="order-return-status" data-completed="{{ $returnStatus['completed'] ? 'true' : 'false' }}">
                {{ $returnStatus['label'] }}
            </span>
        @endforeach
    </div>
@endif
