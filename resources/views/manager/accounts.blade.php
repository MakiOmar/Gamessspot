@extends('layouts.admin')
@push('css')
<style>
    @media screen and ( min-width:1200px ){
        #accounts-table{
            min-width: 1200px;
        }
    }
</style>
@endpush
@section('title', 'Manager - Accounts')

@section('content')
<!-- Region with Emoji -->
@php
    $regionEmojis = config('flags.flags');
@endphp
<div class="container mt-5">
    <h1 class="text-center mb-4">Accounts Management</h1>
    
    {{-- Cache Indicator --}}
    @include('components.cache-indicator')
    
    @can('view-game-accounts')
        @cannot('manage-accounts')
        <div class="alert alert-info text-center">
            You have read-only access to game accounts.
        </div>
        @endcannot

        <!-- Search and Action Buttons -->
        <div class="mb-4">
            <!-- Search Row -->
            <div class="row mb-3">
                <div class="col-12">
                    <div class="alert alert-warning" id="noResultsMessage" style="display: none;">
                        No results found.
                    </div>
                    <div class="d-flex">
                        <!-- Search Box -->
                        <input type="text" class="form-control" id="searchAccount" placeholder="Search accounts by email or game name">
                        <button id="searchButton" type="button" class="btn btn-primary ms-2">
                            Search
                        </button>
                    </div>
                </div>
            </div>
            
            @canany(['manage-accounts', 'import-accounts'])
            <!-- Action Buttons Row -->
            <div class="row">
                <div class="col-12">
                    <div class="d-flex flex-wrap gap-2 justify-content-start">
                        @can('manage-accounts')
                        <!-- Add Account Button -->
                        <a type="button" id="addAccountButton" data-bs-toggle="modal" data-bs-target="#accountModal" class="btn btn-success">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" width="20px" height="20px" class="me-1">
                                <path fill="#FFF" d="M391.5,214.5H297v-93.9c0-4-3.2-7.2-7.2-7.2h-68.1c-4,0-7.2,3.2-7.2,7.2v93.9h-93.9c-4,0-7.2,3.2-7.2,7.2v69.2c0,4,3.2,7.2,7.2,7.2h93.9v93.4c0,4,3.2,7.2,7.2,7.2h68.1c4,0,7.2-3.2,7.2-7.2v-93.4h94.5c4,0,7.2-3.2,7.2-7.2v-69.2C398.7,217.7,395.4,214.5,391.5,214.5z"/>
                            </svg>
                            Add Account
                        </a>
                        @endcan
                        @can('import-accounts')
                            <!-- Import Button -->
                            <button type="button" class="btn btn-info" data-bs-toggle="modal" data-bs-target="#importModal" title="Import Accounts">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20px" height="20px" fill="white" class="me-1">
                                    <path d="M14,2H6A2,2 0 0,0 4,4V20A2,2 0 0,0 6,22H18A2,2 0 0,0 20,20V8L14,2M18,20H6V4H13V9H18V20Z"/>
                                </svg>
                                Import
                            </button>
                            <!-- Template Button -->
                            <a href="{{ route('manager.accounts.template') }}" class="btn btn-outline-secondary" title="Download Template">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20px" height="20px" fill="currentColor" class="me-1">
                                    <path d="M14,2H6A2,2 0 0,0 4,4V20A2,2 0 0,0 6,22H18A2,2 0 0,0 20,20V8L14,2M18,20H6V4H13V9H18V20Z"/>
                                </svg>
                                Template
                            </a>
                        @endcan
                        @can('manage-accounts')
                            <!-- Export Button -->
                            <a href="{{ route('manager.accounts.export') }}" class="btn btn-success" title="Export Accounts">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20px" height="20px" fill="white" class="me-1">
                                    <path d="M14,2H6A2,2 0 0,0 4,4V20A2,2 0 0,0 6,22H18A2,2 0 0,0 20,20V8L14,2M18,20H6V4H13V9H18V20Z"/>
                                </svg>
                                Export
                            </a>
                        @endcan
                    </div>
                </div>
            </div>
            @endcanany
        </div>

        <!-- Scrollable table container -->
        <div style="overflow-x:auto; max-width: 100%; white-space: nowrap;">
            <table id="accounts-table" class="table table-striped table-bordered accounts-responsive-table">
                <thead>
                    <tr role="row">
                        <th style="width:30px">ID</th>
                        <th>Mail</th>
                        <th>Game Name</th>
                        <th>Region</th> <!-- Region will display an emoji -->
                        <th>Offline (PS4)</th>
                        <th>Primary (PS4)</th>
                        <th>Secondary (PS4)</th>
                        <th>Offline (PS5)</th>
                        <th>Primary (PS5)</th>
                        <th>Secondary (PS5)</th>
                        <th>Cost</th>
                        <th>Source</th>
                        <th>Password</th>
                        @can('manage-accounts')
                        <th>Actions</th>
                        @endcan
                    </tr>
                </thead>
                <tbody id="accountTableBody">
                    @include('manager.partials.account_rows', ['accounts' => $accounts])
                </tbody>
            </table>
        </div>

        <!-- Pagination links (if needed) -->
        <!-- Wrapper to be updated by AJAX -->
        <div id="paginationWrapper" class="d-flex justify-content-center mt-4">
            {{ $accounts->links('vendor.pagination.bootstrap-5') }}
        </div>
    @endcan
</div>
<!-- Bootstrap 5 Modal for Adding New Account -->
<div class="modal fade" id="accountModal" tabindex="-1" aria-labelledby="accountModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="accountForm" method="POST">
                <div class="modal-header">
                    <h5 class="modal-title" id="accountModalLabel">Manage Account</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    @csrf
                    <!-- Hidden field for Account ID -->
                    <input type="hidden" id="accountId" name="id">

                    <!-- Mail -->
                    <div class="form-group">
                        <label for="mail">Mail</label>
                        <div class="input-group">
                            <input type="email" class="form-control" id="mail" name="mail" required>
                            <button class="btn btn-outline-secondary" type="button" onclick="copyToClipboard(event, 'mail')" title="Copy email">
                                <i class="bi bi-clipboard"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Password -->
                    <div class="form-group">
                        <label for="password">Password</label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="password" name="password" required>
                            <button class="btn btn-outline-secondary" type="button" onclick="copyToClipboard(event, 'password')" title="Copy password">
                                <i class="bi bi-clipboard"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Purchase source (add mode): Trader, then Purchase Order, then Game line -->
                    <div id="accountSourceSelects" class="border rounded p-2 mb-2 bg-light">
                        <div class="form-group mb-2">
                            <label for="accountTrader">Trader</label>
                            <select class="form-control source-trader" id="accountTrader">
                                <option value="">Select trader</option>
                                @foreach($traders as $trader)
                                    <option value="{{ $trader->id }}">{{ $trader->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group mb-2">
                            <label for="accountPurchaseOrder">Purchase Order</label>
                            <select class="form-control source-po" id="accountPurchaseOrder" disabled>
                                <option value="">Select purchase order</option>
                            </select>
                        </div>
                        <div class="form-group mb-0">
                            <label for="accountLine">Game line</label>
                            <select class="form-control source-line" id="accountLine" name="purchase_order_item_id" disabled>
                                <option value="">Select game</option>
                            </select>
                        </div>
                        @if($traders->isEmpty())
                            <small class="text-danger d-block mt-1">No active traders yet. Create a trader and purchase order first.</small>
                        @endif
                    </div>

                    <!-- Purchase source (edit mode, read-only) -->
                    <div id="accountSourceInfo" class="alert alert-secondary small py-2" style="display: none;"></div>

                    <!-- Game Dropdown -->
                    <div class="form-group">
                        <label for="game">Game</label>
                        <select class="form-control" id="game" name="game_id" required>
                            <option value="">Select a game</option>
                            @foreach($games as $game)
                                <option value="{{ $game->id }}">
                                    {{ $game->title }}
                                    @if(($game->product_type ?? 'game') === 'subscription')
                                        (Subscription)
                                    @endif
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Region -->
                    <div class="form-group">
                        <label for="region">Region</label>
                        <select class="form-control" id="region" name="region" required>
                            @foreach($regionEmojis as $code => $flag)
                                <option value="{{ $code }}">{{ $flag }} {{ $code }}</option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Cost -->
                    <div class="form-group">
                        <label for="cost">Cost</label>
                        <input type="number" step="0.01" class="form-control" id="cost" name="cost" required>
                    </div>

                    <!-- Birth Date -->
                    <div class="form-group">
                        <label for="birthdate">Birth Date</label>
                        <input type="date" class="form-control" id="birthdate" name="birthdate" required>
                    </div>

                    <!-- Login Code -->
                    <div class="form-group">
                        <label for="login_code">Login Code</label>
                        <textarea class="form-control" id="login_code" name="login_code" rows="3"></textarea>
                    </div>

                    <!-- Full sell is a feature (not a stock profile) -->
                    <div id="stock-availability">
                        <div class="form-group">
                            <label>Full sell feature</label>
                            <div class="mb-1">
                                <!-- Enables selling offline+secondary+PS5 as one bundle; keeps PS4 primary -->
                                <label class="checkbox me-3">
                                    <input type="checkbox" id="is_full" name="is_full" value="1">
                                    <span></span> <strong>Full account sell</strong>
                                </label>
                                <!-- Optional: PS5-only stock profile (zeros PS4) -->
                                <label class="checkbox">
                                    <input type="checkbox" id="ps5_only" name="ps5_only" value="1">
                                    <span></span> <strong>PS5 Only</strong>
                                </label>
                            </div>
                            <small class="text-muted d-block" id="full-account-hint">
                                When enabled, this account can be sold as a full bundle (PS4 secondary+offline and all PS5). PS4 primary is kept. Cannot enable if any slot below is already sold.
                            </small>
                        </div>

                        <!-- Per-slot sold flags (disable full feature when any is checked) -->
                        <div id="slot-availability" class="slot-availability">
                            <!-- PS4 Availability -->
                            <div class="form-group">
                                <label for="ps4Availability">PS4 Availability</label>
                                <div class="checkbox-inline">
                                    <label class="checkbox">
                                        <input type="checkbox" name="ps4_primary" value="1" class="ps4-checkbox slot-checkbox">
                                        <span></span> Primary
                                    </label>
                                    <label class="checkbox">
                                        <input type="checkbox" name="ps4_secondary" value="1" class="ps4-checkbox slot-checkbox">
                                        <span></span> Secondary
                                    </label>
                                    <label class="checkbox">
                                        <input type="checkbox" name="ps4_offline1" value="1" class="ps4-checkbox slot-checkbox">
                                        <span></span> Offline 1
                                    </label>
                                    <label class="checkbox">
                                        <input type="checkbox" name="ps4_offline2" value="1" class="ps4-checkbox slot-checkbox">
                                        <span></span> Offline 2
                                    </label>
                                </div>
                            </div>

                            <!-- PS5 Availability -->
                            <div class="form-group">
                                <label for="ps5Availability">PS5 Availability</label>
                                <div class="checkbox-inline">
                                    <label class="checkbox">
                                        <input type="checkbox" name="ps5_primary" value="1" class="ps5-checkbox slot-checkbox">
                                        <span></span> Primary
                                    </label>
                                    <label class="checkbox">
                                        <input type="checkbox" name="ps5_secondary" value="1" class="ps5-checkbox slot-checkbox">
                                        <span></span> Secondary
                                    </label>
                                    <label class="checkbox">
                                        <input type="checkbox" name="ps5_offline" value="1" class="ps5-checkbox slot-checkbox">
                                        <span></span> Offline
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Stock Edit Modal -->
<div class="modal fade" id="stockModal" tabindex="-1" aria-labelledby="stockModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="stockForm" method="POST">
                <div class="modal-header">
                    <h5 class="modal-title" id="stockModalLabel">Edit Account Stock</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    @csrf
                    <input type="hidden" name="_method" value="PATCH">

                    <div class="form-group mb-3">
                        <label for="ps4PrimaryStock">PS4 Primary Stock</label>
                        <input type="number" min="0" class="form-control" id="ps4PrimaryStock" name="ps4_primary_stock" required>
                    </div>

                    <div class="form-group mb-3">
                        <label for="ps4SecondaryStock">PS4 Secondary Stock</label>
                        <input type="number" min="0" class="form-control" id="ps4SecondaryStock" name="ps4_secondary_stock" required>
                    </div>

                    <div class="form-group mb-3">
                        <label for="ps4OfflineStock">PS4 Offline Stock</label>
                        <input type="number" min="0" class="form-control" id="ps4OfflineStock" name="ps4_offline_stock" required>
                    </div>

                    <div class="form-group mb-3">
                        <label for="ps5PrimaryStock">PS5 Primary Stock</label>
                        <input type="number" min="0" class="form-control" id="ps5PrimaryStock" name="ps5_primary_stock" required>
                    </div>

                    <div class="form-group mb-3">
                        <label for="ps5SecondaryStock">PS5 Secondary Stock</label>
                        <input type="number" min="0" class="form-control" id="ps5SecondaryStock" name="ps5_secondary_stock" required>
                    </div>

                    <div class="form-group mb-0">
                        <label for="ps5OfflineStock">PS5 Offline Stock</label>
                        <input type="number" min="0" class="form-control" id="ps5OfflineStock" name="ps5_offline_stock" required>
                    </div>

                    <!-- Persist full-sell feature flag when editing stock -->
                    <div class="form-group mt-3 mb-0">
                        <label class="checkbox">
                            <input type="checkbox" id="stockIsFull" name="is_full" value="1">
                            <span></span> <strong>Full account sell</strong>
                        </label>
                        <small class="text-muted d-block" id="stockFullHint">
                            Only allowed when stocks are pristine (unsold dual or PS5-only defaults).
                        </small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

@can('import-accounts')
<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="importForm" method="POST" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title" id="importModalLabel">Import Accounts</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    @csrf
                    <!-- Every imported row is linked to this trader / purchase order / game line -->
                    <div class="border rounded p-2 mb-3 bg-light">
                        <div class="mb-2">
                            <label for="importTrader" class="form-label">Trader</label>
                            <select class="form-control source-trader" id="importTrader" required>
                                <option value="">Select trader</option>
                                @foreach($traders as $trader)
                                    <option value="{{ $trader->id }}">{{ $trader->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <label for="importPurchaseOrder" class="form-label">Purchase Order</label>
                            <select class="form-control source-po" id="importPurchaseOrder" disabled required>
                                <option value="">Select purchase order</option>
                            </select>
                        </div>
                        <div class="mb-0">
                            <label for="importLine" class="form-label">Game line</label>
                            <select class="form-control source-line" id="importLine" name="purchase_order_item_id" disabled required>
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
                            <strong>Supported formats:</strong> Excel (.xlsx, .xls) and CSV files<br>
                            <strong>Max size:</strong> 10MB<br>
                            <strong>Note:</strong> Stock values are set automatically - you only need to provide the basic account information.
                        </div>
                    </div>
                    
                    <div class="alert alert-info">
                        <h6><i class="fas fa-info-circle"></i> Import Format</h6>
                        <p class="mb-1">Your Excel/CSV file should have these columns:</p>
                        <ul class="mb-0">
                            <li><strong>Mail</strong> - Email address (must be unique)</li>
                            <li><strong>Password</strong> - Account password</li>
                            <li><strong>Region</strong> - Region code (e.g., US, EU)</li>
                            <li><strong>Birthdate</strong> - Birth date (YYYY-MM-DD)</li>
                            <li><strong>Login Code</strong> - Login code</li>
                        </ul>
                        <p class="mb-0 mt-1 small">Game and cost come from the selected purchase order line. The file can't have more rows than the line's remaining quantity.</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <a href="{{ route('manager.accounts.template') }}" class="btn btn-outline-primary me-auto">
                        <i class="fas fa-download"></i> Download Template
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-upload"></i> Import Accounts
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endcan

@endsection
@push('js')
<!-- JavaScript for handling AJAX form submission -->
<script>
    // Copy to clipboard function
    function copyToClipboard(event, fieldId) {
        const field = document.getElementById(fieldId);
        const value = field.value;
        
        if (value) {
            navigator.clipboard.writeText(value).then(function() {
                // Change icon to checkmark temporarily
                const button = event.target.closest('button');
                const icon = button.querySelector('i');
                const originalClass = icon.className;
                
                icon.className = 'bi bi-check-lg text-success';
                
                setTimeout(function() {
                    icon.className = originalClass;
                }, 1500);
            }).catch(function(err) {
                console.error('Failed to copy: ', err);
                alert('Failed to copy to clipboard');
            });
        }
    }

    jQuery(document).ready(function($) {
        // Sync Full sell feature vs sold-slot checkboxes and PS5 Only
        function syncAccountTypeAvailability() {
            const ps5Only = $('#ps5_only').is(':checked');

            $('#slot-availability').removeClass('opacity-50').css('pointer-events', '');

            if (ps5Only) {
                // PS5 Only: lock PS4 as sold flags (server uses ps5_only path, not those flags)
                $('.ps4-checkbox').prop('checked', true).prop('disabled', true);
                $('.ps5-checkbox').prop('disabled', false);

                const ps5Sold = $('.ps5-checkbox:checked').length > 0;
                $('#is_full').prop('disabled', ps5Sold);
                if (ps5Sold) {
                    $('#is_full').prop('checked', false);
                    $('#full-account-hint').text('Full sell feature is disabled because a PS5 slot is marked sold.');
                } else {
                    $('#full-account-hint').text(
                        'PS5 Only + Full sell: normal PS5-only stocks; can sell as a full PS5 bundle.'
                    );
                }
                return;
            }

            $('.slot-checkbox').prop('disabled', false);
            const anySlotSold = $('.slot-checkbox:checked').length > 0;
            $('#is_full').prop('disabled', anySlotSold);
            if (anySlotSold) {
                $('#is_full').prop('checked', false);
                $('#full-account-hint').text('Full sell feature is disabled because one or more slots are marked sold.');
            } else {
                $('#full-account-hint').text(
                    'When enabled, this account can be sold as a full bundle (PS4 secondary+offline and all PS5). PS4 primary is kept.'
                );
            }
        }

        // Trader -> Purchase Order -> Game line cascading selects (shared by add and import)
        const sourceLinesUrl = @js(route('manager.traders.lines', ['trader' => '__ID__']));
        const sourceCache = {};

        function resetSelect($select, placeholder) {
            $select.empty().append($('<option>', { value: '', text: placeholder })).prop('disabled', true).trigger('change.select2');
        }

        // Searchable dropdowns; dropdownParent keeps the search box focusable inside the Bootstrap modal
        function makeSearchable($selects, $modal) {
            $selects.select2({ width: '100%', dropdownParent: $modal });
        }

        function initSourceSelects($trader, $po, $line, onLineChange) {
            let orders = [];
            makeSearchable($trader.add($po).add($line), $trader.closest('.modal'));

            $trader.on('change', function () {
                resetSelect($po, 'Select purchase order');
                resetSelect($line, 'Select game');
                onLineChange(null);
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
                    .done(function (data) { sourceCache[traderId] = data; $po.find('option').first().text('Select purchase order'); render(data); })
                    .fail(function () {
                        $po.find('option').first().text('Select purchase order');
                        $po.trigger('change.select2');
                        Swal.fire({ toast: true, position: 'top-end', icon: 'error', title: 'Could not load purchase orders', showConfirmButton: false, timer: 3000 });
                    });
            });

            $po.on('change', function () {
                resetSelect($line, 'Select game');
                onLineChange(null);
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
                onLineChange($line.find('option:selected').data('item') || null);
            });
        }

        initSourceSelects($('#accountTrader'), $('#accountPurchaseOrder'), $('#accountLine'), function (item) {
            $('#game').val(item ? String(item.game_id) : '').trigger('change');
            $('#cost').val(item ? item.cost_per_account : '');
        });

        initSourceSelects($('#importTrader'), $('#importPurchaseOrder'), $('#importLine'), function (item) {
            $('#importLineHint').text(item
                ? 'Imported ' + item.imported + ' / ' + item.quantity + ' — up to ' + item.remaining + ' row(s) can be imported, cost ' + item.cost_per_account + ' each.'
                : '');
        });

        $('#importModal').on('show.bs.modal', function () {
            $('#importTrader').val('').trigger('change');
        });

        // Game and cost are always derived from the purchase order line (or locked for linked accounts)
        function setGameCostLocked(locked) {
            $('#game').prop('disabled', locked).prop('required', !locked).trigger('change.select2');
            $('#cost').prop('readonly', locked).prop('required', !locked);
        }

        // Handle Add Account Button
        $(document).on('click','#addAccountButton',function() {
            $('#accountModalLabel').text('Add New Account');
            $('#accountForm').attr('action', "{{ route('manager.accounts.store') }}").attr('method', 'POST').removeAttr('data-method').removeData('method');
            $('#accountForm')[0].reset(); // Reset the form
            $('#stock-availability').show();
            $('#is_full, #ps5_only').prop('checked', false).prop('disabled', false);
            $('.slot-checkbox').prop('checked', false).prop('disabled', false);
            $('#accountSourceSelects').show();
            $('#accountSourceInfo').hide().text('');
            $('#accountLine').prop('required', true);
            $('#accountTrader').val('').trigger('change');
            setGameCostLocked(true);
            syncAccountTypeAvailability();
        });

        // Handle Edit Account Button
        $(document).on('click', '.editAccount',function() {
            $('#stock-availability').hide();
            $('#accountModalLabel').text('Edit Account');
            $('#accountForm').attr('action', `/manager/accounts/${$(this).data('id')}`).attr('data-method', 'PUT');

            // Populate form fields with account data
            $('#accountId').val($(this).data('id'));
            $('#mail').val($(this).data('mail'));
            $('#password').val($(this).data('password'));
            $('#game').val($(this).data('game_id')).trigger('change');
            $('#region').val($(this).data('region'));
            $('#cost').val($(this).data('cost'));
            $('#birthdate').val($(this).data('birthdate'));
            $('#login_code').val($(this).data('login_code'));

            // Purchase source is read-only after creation
            const linked = String($(this).data('linked')) === '1';
            $('#accountSourceSelects').hide();
            $('#accountLine').prop('required', false).prop('disabled', true);
            $('#accountSourceInfo').toggle(linked).text(linked ? 'Source: ' + $(this).data('source') + ' (game and cost are locked)' : '');
            setGameCostLocked(linked);
        });

        // Handle Stock Edit Button
        $(document).on('click', '.editStock', function() {
            const button = $(this);
            const form = $('#stockForm');
            const row = button.closest('tr'); // Get the row containing this button
            const accountId = button.attr('data-id') || button.data('id'); // Get account ID from HTML attribute first

            console.log('Edit Stock clicked, accountId:', accountId);
            console.log('Row found:', row.length);
            console.log('Button element:', button[0]);

            form[0].reset();
            form.attr('action', button.attr('data-update-url') || button.data('update-url'));
            form.attr('data-account-id', accountId); // Store as attribute for persistence
            form.data('account-id', accountId); // Store account ID for row update
            form.data('row-reference', row); // Store reference to the row for easier access

            // Read from HTML attributes ONLY using native DOM getAttribute - bypass jQuery completely
            // This ensures we get the actual current value from the DOM
            // IMPORTANT: Re-query the button from DOM to ensure we get the latest version
            const buttonElement = button[0];
            const currentButton = document.querySelector(`button.editStock[data-id="${accountId}"]`);
            const buttonToRead = currentButton || buttonElement;
            
            const ps4Primary = buttonToRead ? (buttonToRead.getAttribute('data-ps4_primary_stock') || '0') : '0';
            const ps4Secondary = buttonToRead ? (buttonToRead.getAttribute('data-ps4_secondary_stock') || '0') : '0';
            const ps4Offline = buttonToRead ? (buttonToRead.getAttribute('data-ps4_offline_stock') || '0') : '0';
            const ps5Primary = buttonToRead ? (buttonToRead.getAttribute('data-ps5_primary_stock') || '0') : '0';
            const ps5Secondary = buttonToRead ? (buttonToRead.getAttribute('data-ps5_secondary_stock') || '0') : '0';
            const ps5Offline = buttonToRead ? (buttonToRead.getAttribute('data-ps5_offline_stock') || '0') : '0';
            
            $('#ps4PrimaryStock').val(ps4Primary);
            $('#ps4SecondaryStock').val(ps4Secondary);
            $('#ps4OfflineStock').val(ps4Offline);
            $('#ps5PrimaryStock').val(ps5Primary);
            $('#ps5SecondaryStock').val(ps5Secondary);
            $('#ps5OfflineStock').val(ps5Offline);
            $('#stockIsFull').prop('checked', (buttonToRead ? buttonToRead.getAttribute('data-is_full') : '0') === '1');
            syncStockFullFeatureAvailability();
            
            console.log('Modal populated with values from native DOM getAttribute:', {
                ps4Primary: ps4Primary,
                ps4Secondary: ps4Secondary,
                ps4Offline: ps4Offline,
                ps5Primary: ps5Primary,
                ps5Secondary: ps5Secondary,
                ps5Offline: ps5Offline,
                buttonElement: buttonElement,
                allAttributes: buttonElement ? {
                    'data-ps4_primary_stock': buttonElement.getAttribute('data-ps4_primary_stock'),
                    'data-ps4_secondary_stock': buttonElement.getAttribute('data-ps4_secondary_stock'),
                    'data-ps4_offline_stock': buttonElement.getAttribute('data-ps4_offline_stock'),
                    'data-ps5_primary_stock': buttonElement.getAttribute('data-ps5_primary_stock'),
                    'data-ps5_secondary_stock': buttonElement.getAttribute('data-ps5_secondary_stock'),
                    'data-ps5_offline_stock': buttonElement.getAttribute('data-ps5_offline_stock')
                } : 'no element'
            });
        });

        // Handle Stock Form Submission
        $('#stockForm').on('submit', function(e) {
            e.preventDefault();

            const form = $(this);
            const submitButton = form.find('button[type=\"submit\"]');
            const originalText = submitButton.html();
            // Try multiple ways to get accountId
            let accountId = form.data('account-id') || form.attr('data-account-id');
            if (!accountId) {
                // Fallback: extract from form action URL
                const actionUrl = form.attr('action');
                const match = actionUrl.match(/\/(\d+)$/);
                if (match) {
                    accountId = match[1];
                }
            }
            console.log('Form submit, accountId:', accountId);

            submitButton.prop('disabled', true).html('<i class=\"fas fa-spinner fa-spin\"></i> Saving...');

            $.ajax({
                url: form.attr('action'),
                method: 'POST',
                data: form.serialize(),
                success: function(response) {
                    console.log('Stock update success, accountId:', accountId);
                    
                    // Get the updated stock values from the form
                    const ps4PrimaryStock = $('#ps4PrimaryStock').val();
                    const ps4SecondaryStock = $('#ps4SecondaryStock').val();
                    const ps4OfflineStock = $('#ps4OfflineStock').val();
                    const ps5PrimaryStock = $('#ps5PrimaryStock').val();
                    const ps5SecondaryStock = $('#ps5SecondaryStock').val();
                    const ps5OfflineStock = $('#ps5OfflineStock').val();
                    
                    console.log('Stock values from form:', {
                        ps4Offline: ps4OfflineStock,
                        ps4Primary: ps4PrimaryStock,
                        ps4Secondary: ps4SecondaryStock,
                        ps5Offline: ps5OfflineStock,
                        ps5Primary: ps5PrimaryStock,
                        ps5Secondary: ps5SecondaryStock
                    });

                    // Try multiple methods to find the row
                    let row = null;
                    
                    // Method 1: Find by data-account-id attribute on the row (most reliable)
                    row = $(`tr[data-account-id="${accountId}"]`);
                    console.log('Method 1 (data-account-id):', row.length);
                    
                    // Method 2: Use stored reference
                    if (!row || !row.length) {
                        const storedRow = form.data('row-reference');
                        if (storedRow && storedRow.length) {
                            row = storedRow;
                            console.log('Method 2 (stored reference):', row.length);
                        }
                    }
                    
                    // Method 3: Find by button with the account ID and traverse to row
                    if (!row || !row.length) {
                        row = $(`button.editStock[data-id="${accountId}"]`).closest('tr');
                        console.log('Method 3 (button closest):', row.length);
                    }
                    
                    // Method 4: Find by selector with :has
                    if (!row || !row.length) {
                        row = $(`tr:has(button.editStock[data-id="${accountId}"])`);
                        console.log('Method 4 (:has selector):', row.length);
                    }
                    
                    if (row && row.length) {
                        console.log('Row found! Updating cells...');
                        // Update table cells (columns are: ID, Mail, Game, Region, PS4 Offline, PS4 Primary, PS4 Secondary, PS5 Offline, PS5 Primary, PS5 Secondary, Cost, Password, Actions)
                        const cells = row.find('td');
                        console.log('Found cells:', cells.length);
                        
                        // Update stock values - use both text() and html() to ensure update
                        if (cells.length > 4) {
                            const cell4 = cells.eq(4);
                            cell4.text(ps4OfflineStock);
                            cell4.html(ps4OfflineStock);
                            console.log('Updated cell 4 (PS4 Offline):', ps4OfflineStock, 'New value:', cell4.text());
                        }
                        if (cells.length > 5) {
                            const cell5 = cells.eq(5);
                            cell5.text(ps4PrimaryStock);
                            cell5.html(ps4PrimaryStock);
                            console.log('Updated cell 5 (PS4 Primary):', ps4PrimaryStock, 'New value:', cell5.text());
                        }
                        if (cells.length > 6) {
                            const cell6 = cells.eq(6);
                            cell6.text(ps4SecondaryStock);
                            cell6.html(ps4SecondaryStock);
                            console.log('Updated cell 6 (PS4 Secondary):', ps4SecondaryStock, 'New value:', cell6.text());
                        }
                        if (cells.length > 7) {
                            const cell7 = cells.eq(7);
                            cell7.text(ps5OfflineStock);
                            cell7.html(ps5OfflineStock);
                            console.log('Updated cell 7 (PS5 Offline):', ps5OfflineStock, 'New value:', cell7.text());
                        }
                        if (cells.length > 8) {
                            const cell8 = cells.eq(8);
                            cell8.text(ps5PrimaryStock);
                            cell8.html(ps5PrimaryStock);
                            console.log('Updated cell 8 (PS5 Primary):', ps5PrimaryStock, 'New value:', cell8.text());
                        }
                        if (cells.length > 9) {
                            const cell9 = cells.eq(9);
                            cell9.text(ps5SecondaryStock);
                            cell9.html(ps5SecondaryStock);
                            console.log('Updated cell 9 (PS5 Secondary):', ps5SecondaryStock, 'New value:', cell9.text());
                        }
                        
                        // Force a reflow to ensure the browser updates the display
                        row[0].offsetHeight;
                        
                        console.log('All cells updated successfully');

                        // Update the mobile-detail-row if it exists (responsive view)
                        const mobileDetailRow = row.next('.mobile-detail-row');
                        if (mobileDetailRow.length) {
                            console.log('Found mobile-detail-row, updating...');
                            const detailContent = mobileDetailRow.find('td');
                            
                            // Update stock values in mobile detail row
                            // The format is: <div><strong>Header:</strong> Value</div>
                            const stockMappings = [
                                { header: 'Offline (PS4)', value: ps4OfflineStock },
                                { header: 'Primary (PS4)', value: ps4PrimaryStock },
                                { header: 'Secondary (PS4)', value: ps4SecondaryStock },
                                { header: 'Offline (PS5)', value: ps5OfflineStock },
                                { header: 'Primary (PS5)', value: ps5PrimaryStock },
                                { header: 'Secondary (PS5)', value: ps5SecondaryStock }
                            ];
                            
                            stockMappings.forEach(function(mapping) {
                                // Try to find the div by matching the header text
                                const detailDiv = detailContent.find('div').filter(function() {
                                    const strongText = $(this).find('strong').text().trim();
                                    return strongText === mapping.header + ':' || strongText === mapping.header;
                                });
                                
                                if (detailDiv.length) {
                                    detailDiv.html('<strong>' + mapping.header + ':</strong> ' + mapping.value);
                                    console.log('Updated mobile detail:', mapping.header, '=', mapping.value);
                                } else {
                                    console.log('Could not find mobile detail div for:', mapping.header);
                                }
                            });
                            
                            // Force update by reading from the actual table cells if direct update didn't work
                            const tableHeaders = $('#accounts-table thead th');
                            const maxVisible = tableHeaders.length > 5 ? 5 : tableHeaders.length; // Assuming maxVisibleCols is 5
                            const hiddenIndexes = [];
                            tableHeaders.each(function(i) {
                                if (i >= maxVisible) {
                                    hiddenIndexes.push(i);
                                }
                            });
                            
                            // Rebuild the detail row content from current cell values
                            let newDetailHTML = '';
                            hiddenIndexes.forEach(function(i) {
                                const headerText = tableHeaders.eq(i).text().trim();
                                const cellValue = cells.eq(i).html();
                                newDetailHTML += '<div><strong>' + headerText + ':</strong> ' + cellValue + '</div>';
                            });
                            
                            if (newDetailHTML) {
                                detailContent.html(newDetailHTML);
                                console.log('Rebuilt mobile detail row with current values');
                            }
                        } else {
                            console.log('Mobile detail row not found, may need to be created by mobileTableToggle');
                        }

                        // Update data attributes on table cells for responsive views
                        // These might be used by mobile/responsive table plugins
                        cells.eq(4).attr('data-label', 'Offline (PS4)');
                        cells.eq(5).attr('data-label', 'Primary (PS4)');
                        cells.eq(6).attr('data-label', 'Secondary (PS4)');
                        cells.eq(7).attr('data-label', 'Offline (PS5)');
                        cells.eq(8).attr('data-label', 'Primary (PS5)');
                        cells.eq(9).attr('data-label', 'Secondary (PS5)');

                        // Update the editStock button data attributes
                        // IMPORTANT: Update ALL buttons with this account ID (in case there are multiple instances)
                        const editStockButtons = $(`button.editStock[data-id="${accountId}"]`);
                        
                        if (editStockButtons.length === 0) {
                            console.error('EditStock button not found for account ID:', accountId);
                        } else {
                            console.log('Found', editStockButtons.length, 'editStock button(s) for account ID:', accountId);
                            
                            // Update all buttons with this account ID
                            editStockButtons.each(function() {
                                const buttonElement = this;
                                const isFullFlag = $('#stockIsFull').is(':checked') ? '1' : '0';

                                // Update HTML data-* attributes using native DOM setAttribute
                                buttonElement.setAttribute('data-ps4_primary_stock', ps4PrimaryStock);
                                buttonElement.setAttribute('data-ps4_secondary_stock', ps4SecondaryStock);
                                buttonElement.setAttribute('data-ps4_offline_stock', ps4OfflineStock);
                                buttonElement.setAttribute('data-ps5_primary_stock', ps5PrimaryStock);
                                buttonElement.setAttribute('data-ps5_secondary_stock', ps5SecondaryStock);
                                buttonElement.setAttribute('data-ps5_offline_stock', ps5OfflineStock);
                                buttonElement.setAttribute('data-is_full', isFullFlag);

                                // Also update via jQuery for consistency
                                const $button = $(buttonElement);
                                $button.attr('data-ps4_primary_stock', ps4PrimaryStock);
                                $button.attr('data-ps4_secondary_stock', ps4SecondaryStock);
                                $button.attr('data-ps4_offline_stock', ps4OfflineStock);
                                $button.attr('data-ps5_primary_stock', ps5PrimaryStock);
                                $button.attr('data-ps5_secondary_stock', ps5SecondaryStock);
                                $button.attr('data-ps5_offline_stock', ps5OfflineStock);
                                $button.attr('data-is_full', isFullFlag);

                                // Remove from jQuery's internal data cache
                                $button.removeData('ps4_primary_stock');
                                $button.removeData('ps4_secondary_stock');
                                $button.removeData('ps4_offline_stock');
                                $button.removeData('ps5_primary_stock');
                                $button.removeData('ps5_secondary_stock');
                                $button.removeData('ps5_offline_stock');
                                $button.removeData('is_full');
                            });
                            
                            // Verify the attributes were actually set by reading directly from DOM
                            const firstButton = editStockButtons[0];
                            console.log('Updated editStock button(s) data attributes:', {
                                accountId: accountId,
                                buttonsFound: editStockButtons.length,
                                ps4_primary_stock: firstButton ? firstButton.getAttribute('data-ps4_primary_stock') : 'no element',
                                ps4_secondary_stock: firstButton ? firstButton.getAttribute('data-ps4_secondary_stock') : 'no element',
                                ps4_offline_stock: firstButton ? firstButton.getAttribute('data-ps4_offline_stock') : 'no element',
                                ps5_primary_stock: firstButton ? firstButton.getAttribute('data-ps5_primary_stock') : 'no element',
                                ps5_secondary_stock: firstButton ? firstButton.getAttribute('data-ps5_secondary_stock') : 'no element',
                                ps5_offline_stock: firstButton ? firstButton.getAttribute('data-ps5_offline_stock') : 'no element',
                                allButtons: editStockButtons.map(function() {
                                    return {
                                        element: this,
                                        ps4_offline: this.getAttribute('data-ps4_offline_stock'),
                                        ps4_primary: this.getAttribute('data-ps4_primary_stock')
                                    };
                                }).get()
                            });
                        }

                        // Also update the editAccount button data attributes to keep them in sync
                        const editAccountButton = row.find('button.editAccount');
                        if (editAccountButton.length) {
                            editAccountButton.attr('data-ps4_primary', ps4PrimaryStock);
                            editAccountButton.attr('data-ps4_secondary', ps4SecondaryStock);
                            editAccountButton.attr('data-ps4_offline', ps4OfflineStock);
                            editAccountButton.attr('data-ps5_primary', ps5PrimaryStock);
                            editAccountButton.attr('data-ps5_secondary', ps5SecondaryStock);
                            editAccountButton.attr('data-ps5_offline', ps5OfflineStock);
                            editAccountButton.data('ps4_primary', ps4PrimaryStock);
                            editAccountButton.data('ps4_secondary', ps4SecondaryStock);
                            editAccountButton.data('ps4_offline', ps4OfflineStock);
                            editAccountButton.data('ps5_primary', ps5PrimaryStock);
                            editAccountButton.data('ps5_secondary', ps5SecondaryStock);
                            editAccountButton.data('ps5_offline', ps5OfflineStock);
                        }

                        // Note: mobileTableToggle doesn't have a refresh method, so we manually update the detail row above
                        // If the table needs to be re-initialized, we would need to remove and re-add the plugin
                        
                        // Trigger a custom event for any listeners that might need to update views
                        $(document).trigger('accountStockUpdated', [accountId, {
                            ps4_primary_stock: ps4PrimaryStock,
                            ps4_secondary_stock: ps4SecondaryStock,
                            ps4_offline_stock: ps4OfflineStock,
                            ps5_primary_stock: ps5PrimaryStock,
                            ps5_secondary_stock: ps5SecondaryStock,
                            ps5_offline_stock: ps5OfflineStock
                        }]);
                    } else {
                        console.error('Row not found for account ID:', accountId);
                        console.log('Attempted selectors:', {
                            dataAccountId: $(`tr[data-account-id="${accountId}"]`).length,
                            storedReference: form.data('row-reference') ? form.data('row-reference').length : 0,
                            buttonClosest: $(`button.editStock[data-id="${accountId}"]`).closest('tr').length,
                            hasSelector: $(`tr:has(button.editStock[data-id="${accountId}"])`).length
                        });
                        console.log('All rows with data-account-id:', $('tr[data-account-id]').length);
                        console.log('All editStock buttons:', $('button.editStock').length);
                    }

                    // Hide modal and show success message
                    $('#stockModal').modal('hide');
                    
                    Swal.fire({
                        title: 'Success!',
                        text: response.success,
                        icon: 'success',
                        confirmButtonText: 'OK'
                    });
                },
                error: function(xhr) {
                    let message = 'Failed to update stock. Please try again.';

                    if (xhr.responseJSON) {
                        if (xhr.responseJSON.errors) {
                            message = Object.values(xhr.responseJSON.errors).flat().join('\\n');
                        } else if (xhr.responseJSON.message) {
                            message = xhr.responseJSON.message;
                        }
                    }

                    Swal.fire('Error', message, 'error');
                },
                complete: function() {
                    submitButton.prop('disabled', false).html(originalText);
                }
            });
        });
        // Handle form submission
        $('#accountForm').on('submit', function(e) {
            e.preventDefault();
            var formData = new FormData(this);
            let formAction = $(this).attr('action');
            if ( $(this).data('method') === 'PUT' ) {
                formData.append('_method', 'PUT');
            }
            $.ajax({
                url: formAction,
                method: 'POST',
                data: formData,
                contentType: false, // Required for FormData
                processData: false, // Required for FormData
                success: function(response) {
                    $('#accountModal').modal('hide');
                    Swal.fire({
                        title: 'Success!',
                        text: response.success,
                        icon: 'success',
                        confirmButtonText: 'OK'
                    });
                    location.reload(); // Reload to reflect changes
                },
                error: function(xhr) {
                    const res = xhr.responseJSON || {};
                    const text = res.errors
                        ? Object.values(res.errors).map(function (messages) { return messages[0]; }).join('\n')
                        : (res.error || res.message || 'Could not save the account. Please try again.');
                    Swal.fire({
                        title: 'Error',
                        text: text,
                        icon: 'error',
                        confirmButtonText: 'OK'
                    });
                }
            });
        });

        $('#searchButton').on('click', function () {
            let query = $('#searchAccount').val();
            if (query.length >= 3) {
                $.ajax({
                    url: "{{ route('manager.accounts.search') }}",
                    method: 'GET',
                    data: { search: query },
                    success: function (response) {
                        if (response.rows.trim() === '') {
                            $('#noResultsMessage').show();
                        } else {
                            $('#noResultsMessage').hide();
                            $('#accountTableBody').html(response.rows);
                            $('#paginationWrapper').html(response.pagination);
                        }
                    },
                    error: function () {
                        Swal.fire('Error', 'Could not fetch data.', 'error');
                    }
                });
            } else {
                Swal.fire('Info', 'Please enter at least 3 characters to search.', 'info');
            }
        });
        $(document).on('click', '#search-pagination .pagination a', function(e) {
            e.preventDefault();
            let url = $(this).attr('href');
            let query = $('#searchAccount').val();

            $.ajax({
                url: url,
                method: 'GET',
                data: { search: query },
                success: function (response) {
                    $('#accountTableBody').html(response.rows);
                    $('#paginationWrapper').html(response.pagination);
                }
            });
        });

        // Handle Import Form Submission
        $('#importForm').on('submit', function(e) {
            e.preventDefault();
            
            let formData = new FormData(this);
            let fileInput = $('#importFile')[0];
            
            // Validate purchase order line and file selection
            if (!$('#importLine').val()) {
                Swal.fire('Error', 'Select a trader, purchase order and game line first.', 'error');
                return;
            }
            if (!fileInput.files.length) {
                Swal.fire('Error', 'Please select a file to import.', 'error');
                return;
            }
            
            // Show loading state
            let submitBtn = $(this).find('button[type="submit"]');
            let originalText = submitBtn.html();
            submitBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Importing...');
            
            $.ajax({
                url: "{{ route('manager.accounts.import') }}",
                method: 'POST',
                data: formData,
                contentType: false,
                processData: false,
                success: function(response) {
                    $('#importModal').modal('hide');
                    Swal.fire({
                        title: 'Success!',
                        text: response.success,
                        icon: 'success',
                        confirmButtonText: 'OK'
                    }).then(() => {
                        location.reload(); // Reload to show new accounts
                    });
                },
                error: function(xhr) {
                    // Server messages may echo spreadsheet content, so escape each one before rendering as HTML
                    const escapeHtml = function (value) { return $('<div>').text(String(value)).html(); };
                    let errorMessage = 'Import failed. Please check your file format.';

                    if (xhr.responseJSON && xhr.responseJSON.error) {
                        errorMessage = escapeHtml(xhr.responseJSON.error);
                    } else if (xhr.responseJSON && xhr.responseJSON.errors) {
                        let errors = xhr.responseJSON.errors;
                        errorMessage = Object.values(errors).flat().map(escapeHtml).join('<br>');
                    }
                    
                    Swal.fire({
                        title: 'Import Failed',
                        html: errorMessage,
                        icon: 'error',
                        confirmButtonText: 'OK'
                    });
                },
                complete: function() {
                    // Reset button state
                    submitBtn.prop('disabled', false).html(originalText);
                }
            });
        });

        // Stock modal: only allow enabling full sell when stocks match pristine defaults
        function stocksLookPristine(s) {
            const dual = s.p4p === 1 && s.p4s === 1 && s.p4o === 2 && s.p5p === 1 && s.p5s === 1 && s.p5o === 1;
            const ps5Only = s.p4p === 0 && s.p4s === 0 && s.p4o === 0 && s.p5p === 1 && s.p5s === 1 && s.p5o === 2;
            return dual || ps5Only;
        }

        function syncStockFullFeatureAvailability() {
            const s = {
                p4p: parseInt($('#ps4PrimaryStock').val(), 10) || 0,
                p4s: parseInt($('#ps4SecondaryStock').val(), 10) || 0,
                p4o: parseInt($('#ps4OfflineStock').val(), 10) || 0,
                p5p: parseInt($('#ps5PrimaryStock').val(), 10) || 0,
                p5s: parseInt($('#ps5SecondaryStock').val(), 10) || 0,
                p5o: parseInt($('#ps5OfflineStock').val(), 10) || 0,
            };
            const pristine = stocksLookPristine(s);
            if (!pristine) {
                $('#stockIsFull').prop('checked', false).prop('disabled', true);
                $('#stockFullHint').text('Full sell cannot be enabled: stocks are not pristine (something already sold or custom values).');
            } else {
                $('#stockIsFull').prop('disabled', false);
                $('#stockFullHint').text('Only allowed when stocks are pristine (unsold dual or PS5-only defaults).');
            }
        }

        $('#stockModal').on('input change', 'input[type=number]', syncStockFullFeatureAvailability);

        // Full sell feature / PS5 Only / sold-slot checkboxes
        $('#is_full, #ps5_only').on('change', function() {
            syncAccountTypeAvailability();
        });
        $(document).on('change', '.slot-checkbox', function() {
            syncAccountTypeAvailability();
        });

        // Handle account deletion
        $(document).on('click', '.deleteAccount', function (e) {
            e.preventDefault();

            const accountId = $(this).data('id');
            const accountMail = $(this).data('mail');

            Swal.fire({
                title: 'Delete account?',
                text: `This will permanently remove ${accountMail}.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                confirmButtonText: 'Yes, delete',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    $.ajax({
                        url: '/manager/accounts/' + accountId,
                        method: 'POST',
                        data: {
                            _method: 'DELETE',
                            _token: '{{ csrf_token() }}'
                        },
                        success: function (response) {
                            Swal.fire({
                                title: 'Deleted!',
                                text: response.message || 'Account deleted successfully.',
                                icon: 'success',
                                confirmButtonText: 'OK'
                            }).then(() => {
                                location.reload();
                            });
                        },
                        error: function (xhr) {
                            const message = xhr.responseJSON && xhr.responseJSON.message
                                ? xhr.responseJSON.message
                                : 'Failed to delete the account. Please try again.';

                            Swal.fire({
                                title: 'Error',
                                text: message,
                                icon: 'error',
                                confirmButtonText: 'OK'
                            });
                        }
                    });
                }
            });
        });

        // Special PS5 Offline Logic: If only PS5 offline is checked, add two offline stocks
        $('input[name="ps5_offline"]').on('change', function() {
            const ps5OfflineChecked = $(this).is(':checked');
            const ps5PrimaryChecked = $('input[name="ps5_primary"]').is(':checked');
            const ps5SecondaryChecked = $('input[name="ps5_secondary"]').is(':checked');
            
            // If only PS5 offline is checked (and no primary/secondary), add a second offline checkbox
            if (ps5OfflineChecked && !ps5PrimaryChecked && !ps5SecondaryChecked) {
                // Add a second PS5 offline checkbox if it doesn't exist
                if ($('input[name="ps5_offline2"]').length === 0) {
                    const ps5OfflineContainer = $(this).closest('.checkbox-inline');
                    ps5OfflineContainer.append(`
                        <label class="checkbox">
                            <input type="checkbox" name="ps5_offline2" value="1" class="ps5-checkbox">
                            <span></span> Offline 2
                        </label>
                    `);
                    
                    // Re-bind the change event for the new checkbox
                    $('input[name="ps5_offline2"]').on('change', function() {
                        // No master checkbox logic needed anymore
                    });
                }
            } else if (!ps5OfflineChecked || ps5PrimaryChecked || ps5SecondaryChecked) {
                // Remove the second offline checkbox if it exists
                $('input[name="ps5_offline2"]').closest('label').remove();
            }
        });

    });
    jQuery(document).ready(function ($) {
        $('.accounts-responsive-table').mobileTableToggle({
            maxVisibleColsDesktop: 5,
            enableOnDesktop: true
        });

        // Listen for account stock updates to refresh responsive views
        $(document).on('accountStockUpdated', function(e, accountId, stockData) {
            // Refresh the responsive table view
            if (typeof $.fn.mobileTableToggle !== 'undefined') {
                $('#accounts-table').mobileTableToggle('refresh');
            }
            
            // Update any detail views or modals that might be showing this account's information
            // This ensures responsive/mobile views get updated
            const row = $(`tr:has(button.editStock[data-id="${accountId}"])`);
            if (row.length) {
                // Force a re-render by triggering a resize event (some responsive plugins listen to this)
                $(window).trigger('resize');
            }
        });
    });
</script>
@can('void-trader-transactions')
@include('manager.traders.partials.helpers_js')
<script>
    jQuery(function ($) {
        // Undo a wrong import: reason prompt, then remove the account and free its purchase order slot
        $(document).on('click', '.removeFromPo', function () {
            const $btn = $(this);
            TraderUi.confirmVoid($btn.data('url'), '', function () {
                setTimeout(function () { location.reload(); }, 600);
            }, {
                title: 'Remove ' + TraderUi.escapeHtml($btn.data('mail')) + ' from ' + TraderUi.escapeHtml($btn.data('po')) + '?',
                text: 'The account is deleted and its slot on the purchase order is freed, so the correct account can be imported. The order total and trader balance do not change. Only unsold accounts can be removed.',
                placeholder: 'Reason (required)',
                confirmText: 'Remove'
            });
        });
    });
</script>
@endcan
@endpush