@foreach ($accounts as $account)
<tr>
    <td>{{ $account->id }}</td>
    <td>{{ $account->mail }}</td>
    <td>{{ $account->game?->title }}</td>
    <td>
        <input type="number" class="form-control form-control-sm" min="0" data-field="signin_stock" value="{{ $account->signin_stock }}">
    </td>
    <td>
        <input type="number" class="form-control form-control-sm" min="0" data-field="home_stock" value="{{ $account->home_stock }}">
    </td>
    <td>
        <input type="checkbox" data-field="is_full" @checked($account->is_full)>
    </td>
    <td>{{ $account->cost }}</td>
    <td>
        @can('manage-accounts')
            <button type="button" class="btn btn-sm btn-success save-xbox-stock" data-id="{{ $account->id }}">Save</button>
        @endcan
    </td>
</tr>
@endforeach
