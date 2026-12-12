@php
    $moneyIcon = '<svg xmlns="http://www.w3.org/2000/svg" xml:space="preserve" width="30px" height="30px" viewBox="0 0 2048 2048"><defs><style type="text/css">.fil1{fill:#fff;fill-rule:nonzero}</style></defs><g><path class="fil1" d="M1024 384c-353.4 0-640 286.6-640 640s286.6 640 640 640 640-286.6 640-640-286.6-640-640-640zm0 128c282.8 0 512 229.2 512 512s-229.2 512-512 512-512-229.2-512-512 229.2-512 512-512z"/></g></svg>';
    $up = '<svg width="22px" height="18px" viewBox="0 0 512 512"><polygon fill="#fff" points="256,10 106,210 186,210 186,366 326,366 326,210 406,210"/></svg>';
    $isBlocked = auth()->user()->storeProfile ? auth()->user()->storeProfile->isBlockedForGame($game->id) : false;
    $types = [
        'signin' => ['stock' => 'signin_stock', 'price' => 'signin_price', 'status' => 'signin_status', 'color' => '#1bc5bd'],
        'home' => ['stock' => 'home_stock', 'price' => 'home_price', 'status' => 'home_status', 'color' => '#ffa800'],
    ];
@endphp

<div class="col-md-4 mb-4 game-card">
    <div class="card">
        @if ($game->image_url)
            <img src="{{ asset($game->image_url) }}" class="card-img-top" alt="{{ $game->title }}" loading="lazy" decoding="async">
        @else
            <div class="card-img-top"></div>
        @endif
        <div class="card-body text-center">
            <h5 class="card-title float-none">{{ $game->title }}</h5>
            <br>
            @if (!$isBlocked)
                @foreach ($types as $type => $meta)
                    @php
                        $stock = (int) ($game->{$meta['stock']} ?? 0);
                        $price = $game->{$meta['price']} ?? 0;
                        $status = (bool) ($game->{$meta['status']} ?? false);
                        $active = ($status && $stock >= 1) ? 'open-modal' : 'disabled';
                    @endphp
                    <a title="{{ ucfirst($type) }}"
                       class="d-inline-flex justify-content-center align-items-center rounded text-light font-weight-bold {{ $active }}"
                       style="padding:5px;margin:3px;background-color: {{ $meta['color'] }};"
                       data-game-id="{{ $game->id }}"
                       data-game-title="{{ $game->title }}"
                       data-type="{{ $type }}"
                       data-platform="xbox">
                        {!! $up !!}{{ $stock }}
                        <span>&nbsp;|&nbsp;</span>
                        {!! $moneyIcon !!}{{ $price }}
                    </a>
                @endforeach
                @php
                    $fullStock = (int) ($game->full_stock ?? 0);
                    $fullActive = $fullStock >= 1 ? 'open-modal' : 'disabled';
                @endphp
                <a title="Full"
                   class="d-inline-flex justify-content-center align-items-center rounded text-light font-weight-bold {{ $fullActive }}"
                   style="padding:5px;margin:3px;background-color: #8950fc;"
                   data-game-id="{{ $game->id }}"
                   data-game-title="{{ $game->title }}"
                   data-type="full"
                   data-platform="xbox">
                    {!! $up !!}{{ $fullStock }}
                    <span>&nbsp;|&nbsp;</span>
                    {!! $moneyIcon !!}{{ $game->full_price }}
                </a>
            @else
                <div class="alert alert-warning mt-2" role="alert">
                    You are not allowed to sell this game due to restrictions on your store profile.
                </div>
            @endif
        </div>
    </div>
</div>
