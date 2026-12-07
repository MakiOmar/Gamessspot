{{-- Fetches a replacement login code for an order; disabled once the per-order cap is used up. --}}
@can('manage-sell-log')
    @if ($order->account_id
        && \App\Services\AccountLoginCodeService::deliversCodeForSoldItem($order->sold_item)
        && ! Auth::user()->roles->contains('name', 'accountant'))
        @php
            $loginCodeFetches = (int) $order->login_code_fetches;
            $loginCodeMax     = \App\Services\AccountLoginCodeService::MAX_REFETCHES;
        @endphp
        <button type="button" class="btn btn-info btn-sm fetch-login-code"
            data-order-id="{{ $order->id }}" data-fetches="{{ $loginCodeFetches }}"
            @disabled($loginCodeFetches >= $loginCodeMax)>
            New Code (<span class="fetch-login-code-count">{{ $loginCodeFetches }}</span>/{{ $loginCodeMax }})
        </button>
    @endif
@endcan
