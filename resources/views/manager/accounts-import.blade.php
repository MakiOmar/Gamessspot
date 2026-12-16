@extends('layouts.admin')

@section('title', 'Manager - Import Accounts')

@section('content')
<div class="container mt-5" style="max-width: 720px;">
    <h1 class="text-center mb-2">Import Accounts</h1>
    <p class="text-center text-muted mb-4">
        Upload PlayStation accounts against a purchase order line. You cannot browse or edit the accounts list with this permission.
    </p>

    <div class="card">
        <div class="card-body">
            <form id="importForm" method="POST" enctype="multipart/form-data">
                @csrf

                <div class="border rounded p-3 mb-3 bg-light">
                    <div class="mb-2">
                        <label for="importTrader" class="form-label">Trader</label>
                        <select class="form-control" id="importTrader" required>
                            <option value="">Select trader</option>
                            @foreach($traders as $trader)
                                <option value="{{ $trader->id }}">{{ $trader->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-2">
                        <label for="importPurchaseOrder" class="form-label">Purchase Order</label>
                        <select class="form-control" id="importPurchaseOrder" disabled required>
                            <option value="">Select purchase order</option>
                        </select>
                    </div>
                    <div class="mb-0">
                        <label for="importLine" class="form-label">Game line</label>
                        <select class="form-control" id="importLine" name="purchase_order_item_id" disabled required>
                            <option value="">Select game</option>
                        </select>
                        <small class="form-text text-muted" id="importLineHint"></small>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="importFile" class="form-label">Select Excel/CSV File</label>
                    <input type="file" class="form-control" id="importFile" name="file"
                           accept=".xlsx,.xls,.csv" required>
                    <div class="form-text">
                        <strong>Supported formats:</strong> Excel (.xlsx, .xls) and CSV<br>
                        <strong>Max size:</strong> 10MB
                    </div>
                </div>

                <div class="alert alert-info">
                    <h6 class="mb-2">Import format</h6>
                    <p class="mb-1">Your file should have these columns:</p>
                    <ul class="mb-0">
                        <li><strong>Mail</strong> — email (must be unique)</li>
                        <li><strong>Password</strong></li>
                        <li><strong>Region</strong> — e.g. US, EU</li>
                        <li><strong>Birthdate</strong> — YYYY-MM-DD</li>
                        <li><strong>Login Code</strong></li>
                    </ul>
                    <p class="mb-0 mt-2 small">Game and cost come from the purchase order line. File rows cannot exceed remaining quantity.</p>
                </div>

                <div class="d-flex flex-wrap gap-2 justify-content-between">
                    <a href="{{ route('manager.accounts.template') }}" class="btn btn-outline-secondary">
                        Download Template
                    </a>
                    <button type="submit" class="btn btn-primary">
                        Import Accounts
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('js')
<script>
jQuery(document).ready(function ($) {
    const sourceLinesUrl = @js(route('manager.traders.lines', ['trader' => '__ID__']));
    const sourceCache = {};
    const $trader = $('#importTrader');
    const $po = $('#importPurchaseOrder');
    const $line = $('#importLine');
    let orders = [];

    function resetSelect($select, placeholder) {
        $select.empty().append($('<option>', { value: '', text: placeholder })).prop('disabled', true).trigger('change.select2');
    }

    $trader.add($po).add($line).select2({ width: '100%' });

    $trader.on('change', function () {
        resetSelect($po, 'Select purchase order');
        resetSelect($line, 'Select game');
        $('#importLineHint').text('');
        const traderId = $(this).val();
        if (!traderId) return;

        const render = function (data) {
            orders = data.purchase_orders || [];
            if (!orders.length) {
                $po.find('option').first().text('No active purchase orders for this trader');
                $po.trigger('change.select2');
                return;
            }
            orders.forEach(function (order) {
                $po.append($('<option>', { value: order.id, text: order.po_number + ' (' + order.purchase_date + ')' }));
            });
            $po.prop('disabled', false).trigger('change.select2');
        };

        if (sourceCache[traderId]) {
            render(sourceCache[traderId]);
            return;
        }

        $po.find('option').first().text('Loading…');
        $po.trigger('change.select2');
        $.getJSON(sourceLinesUrl.replace('__ID__', traderId))
            .done(function (data) {
                sourceCache[traderId] = data;
                $po.find('option').first().text('Select purchase order');
                render(data);
            })
            .fail(function () {
                $po.find('option').first().text('Select purchase order');
                $po.trigger('change.select2');
                Swal.fire({ toast: true, position: 'top-end', icon: 'error', title: 'Could not load purchase orders', showConfirmButton: false, timer: 3000 });
            });
    });

    $po.on('change', function () {
        resetSelect($line, 'Select game');
        $('#importLineHint').text('');
        const order = orders.find(function (o) { return String(o.id) === String($po.val()); });
        if (!order) return;
        order.items.forEach(function (item) {
            $line.append($('<option>', {
                value: item.id,
                text: item.game_title + ' — ' + item.remaining + ' of ' + item.quantity + ' remaining @ ' + item.cost_per_account,
                disabled: item.remaining < 1
            }).data('item', item));
        });
        $line.prop('disabled', false).trigger('change.select2');
    });

    $line.on('change', function () {
        const item = $line.find('option:selected').data('item') || null;
        $('#importLineHint').text(item
            ? 'Imported ' + item.imported + ' / ' + item.quantity + ' — up to ' + item.remaining + ' row(s) can be imported, cost ' + item.cost_per_account + ' each.'
            : '');
    });

    $('#importForm').on('submit', function (e) {
        e.preventDefault();

        if (!$line.val()) {
            Swal.fire('Error', 'Select a trader, purchase order and game line first.', 'error');
            return;
        }
        if (!$('#importFile')[0].files.length) {
            Swal.fire('Error', 'Please select a file to import.', 'error');
            return;
        }

        const submitBtn = $(this).find('button[type="submit"]');
        const originalText = submitBtn.html();
        submitBtn.prop('disabled', true).html('Importing…');

        $.ajax({
            url: @js(route('manager.accounts.import')),
            method: 'POST',
            data: new FormData(this),
            contentType: false,
            processData: false,
            success: function (response) {
                Swal.fire({
                    title: 'Success!',
                    text: response.success,
                    icon: 'success',
                    confirmButtonText: 'OK'
                }).then(function () {
                    $('#importForm')[0].reset();
                    $trader.val('').trigger('change');
                    $('#importFile').val('');
                });
            },
            error: function (xhr) {
                const escapeHtml = function (value) { return $('<div>').text(String(value)).html(); };
                let errorMessage = 'Import failed. Please check your file format.';

                if (xhr.responseJSON && xhr.responseJSON.error) {
                    errorMessage = escapeHtml(xhr.responseJSON.error);
                } else if (xhr.responseJSON && xhr.responseJSON.errors) {
                    errorMessage = Object.values(xhr.responseJSON.errors).flat().map(escapeHtml).join('<br>');
                }

                Swal.fire({
                    title: 'Import Failed',
                    html: errorMessage,
                    icon: 'error',
                    confirmButtonText: 'OK'
                });
            },
            complete: function () {
                submitBtn.prop('disabled', false).html(originalText);
            }
        });
    });
});
</script>
@endpush
