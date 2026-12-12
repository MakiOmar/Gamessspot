@foreach($psGames as $game)
    @if(($n ?? null) === 'xbox' || ($consoleFamily ?? null) === 'xbox')
        @include('manager.partials.xbox_game_card', [
            'game' => $game,
            'platform' => 'xbox'
        ])
    @else
        @include('manager.partials.game_card', [
            'game' => $game,
            'platform' => $n
        ])
    @endif
@endforeach
