@extends('layouts.admin')

@section('title', 'Manager - Xbox Accounts')

@section('content')
<div class="container-fluid">
    <h1 class="text-center mb-4">Xbox Accounts</h1>

    <div class="mb-3">
        <input type="text" id="searchBox" class="form-control" placeholder="Search by email or game...">
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-striped">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Mail</th>
                    <th>Game</th>
                    <th>Sign-in</th>
                    <th>Home</th>
                    <th>Full</th>
                    <th>Cost</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="accountRows">
                @include('manager.partials.xbox_account_rows', ['accounts' => $accounts])
            </tbody>
        </table>
    </div>
    <div id="search-pagination">{{ $accounts->links('vendor.pagination.bootstrap-5') }}</div>
</div>

@can('manage-accounts')
<div class="modal fade" id="createXboxAccountModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="createXboxAccountForm" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Add Xbox Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label">Email</label>
                <input type="email" name="mail" class="form-control mb-2" required>
                <label class="form-label">Password</label>
                <input type="text" name="password" class="form-control mb-2" required>
                <label class="form-label">Region</label>
                <input type="text" name="region" class="form-control mb-2" maxlength="2" required>
                <label class="form-label">Birthdate</label>
                <input type="date" name="birthdate" class="form-control mb-2" required>
                <label class="form-label">Login codes</label>
                <input type="text" name="login_code" class="form-control mb-2">
                <label class="form-label">Purchase order line ID</label>
                <input type="number" name="purchase_order_item_id" class="form-control mb-2" required>
                <div class="form-check mb-2">
                    <input type="checkbox" class="form-check-input" name="is_full" value="1" id="xboxIsFull" checked>
                    <label class="form-check-label" for="xboxIsFull">Full sell enabled</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-success">Create</button>
            </div>
        </form>
    </div>
</div>

<button type="button" class="btn btn-primary position-fixed" style="bottom: 24px; right: 24px;" data-bs-toggle="modal" data-bs-target="#createXboxAccountModal">
    Add Xbox Account
</button>
@endcan
@endsection

@push('js')
<script>
jQuery(function ($) {
    let timer;
    $('#searchBox').on('input', function () {
        clearTimeout(timer);
        const q = $(this).val();
        timer = setTimeout(function () {
            $.get(@json(route('manager.xbox-accounts.search')), { search: q }, function (res) {
                $('#accountRows').html(res.rows);
                $('#search-pagination').html(res.pagination);
            });
        }, 300);
    });

    $('#createXboxAccountForm').on('submit', function (e) {
        e.preventDefault();
        $.ajax({
            url: @json(route('manager.xbox-accounts.store')),
            method: 'POST',
            data: $(this).serialize(),
            success: function () { location.reload(); },
            error: function (xhr) {
                Swal.fire('Error', (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || 'Failed', 'error');
            }
        });
    });

    $(document).on('click', '.save-xbox-stock', function () {
        const id = $(this).data('id');
        const $row = $(this).closest('tr');
        $.ajax({
            url: '/manager/xbox-accounts/' + id + '/stock',
            method: 'POST',
            data: {
                _method: 'PATCH',
                _token: @json(csrf_token()),
                signin_stock: $row.find('[data-field=signin_stock]').val(),
                home_stock: $row.find('[data-field=home_stock]').val(),
                is_full: $row.find('[data-field=is_full]').is(':checked') ? 1 : 0
            },
            success: function () {
                Swal.fire('Saved', 'Stock updated', 'success');
            },
            error: function (xhr) {
                Swal.fire('Error', (xhr.responseJSON && xhr.responseJSON.error) || 'Failed', 'error');
            }
        });
    });
});
</script>
@endpush
