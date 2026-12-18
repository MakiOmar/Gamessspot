@extends('layouts.admin')

@php
    $pageTitle = $pageTitle ?? 'Manager - Games';
    $pageHeading = $pageHeading ?? null;
    $pageDescription = $pageDescription ?? null;
    $showSearch = $showSearch ?? true;
    $searchRoute = $searchRoute ?? (($n ?? 4) == 4 ? route('manager.games.search.ps4') : route('manager.games.search.ps5'));
@endphp

@push('css')
<link rel="stylesheet" href="{{ asset('assets/css/intlTelInput.min.css') }}">
<style>
    label{
        display:block
    }
    div.iti{
        width: 100%
    }
    .disabled{
        opacity: 0.4;
    }
    .game-card .card-body{
        padding: 5px;
        margin-bottom: 20px;
    }
    #gamesListings{
        max-width: 1200px;
    }
    /* Fixed height reserves space before lazy images load, preventing layout shift */
    #gamesListings .card-img-top{
        height: 250px;
        object-fit: contain;
        object-position: center;
    }
</style>
@endpush
@section('title', $pageTitle)

@section('content')
    <div class="container mb-4">
        @if($pageHeading || $pageDescription)
            <div class="mb-3">
                @if($pageHeading)
                    <h1 class="h3 mb-1">{{ $pageHeading }}</h1>
                @endif
                @if($pageDescription)
                    <p class="text-muted mb-0">{{ $pageDescription }}</p>
                @endif
            </div>
        @endif
        {{-- Cache Indicator --}}
        @include('components.cache-indicator')
        
        @if($showSearch)
            <div class="row d-flex justify-content-center mt-3">
                <div class="col-md-6">
                    <input type="text" id="searchBox" class="form-control" placeholder="Search games...">
                </div>
            </div>
        @endif
    </div>
    <div class="container" id="gamesListings">
        <div class="row">
            @include('manager.partials.games_list', ['psGames' => $psGames, 'n' => $n, 'consoleFamily' => $consoleFamily ?? null])
        </div>
        {{--
        <div class="d-flex justify-content-center mt-4">
            {{ $psGames->links('vendor.pagination.bootstrap-5') }}
        </div>
        --}}
    </div>

    <!-- Game Modal -->
    <div class="modal fade" id="gameModal" tabindex="-1" aria-labelledby="gameModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="gameModalLabel">Game Title</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" data-bs-target="#gameModal"></button>
                </div>
                <div class="modal-body">
                    <form id="orderForm">
                        <div class="form-group">
                            <label>Store Profile</label>
                            
                            @if(auth()->user()->roles->contains('name', 'admin')) <!-- Check if the user has the 'admin' role -->
                                <select class="form-control" name="store_profile_id" required>
                                    @foreach ($storeProfiles as $profile)
                                        <option value="{{ $profile->id }}">{{ $profile->name }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input type="hidden" name="store_profile_id" value="{{ auth()->user()->store_profile_id ?? '0' }}">
                                <!-- Optionally display the store profile name, handling if storeProfile relation is null -->
                                <p>{{ auth()->user()->storeProfile->name ?? 'No Store Profile Assigned' }}</p>
                            @endif
                        </div>
                        <div class="form-group">
                            <label>Client Phone:</label>
                            <input type="text" class="form-control" placeholder="Enter Client Phone" name="buyer_phone" id="buyer_phone" required>
                        </div>                        
                        <div class="form-group">
                            <label>Client Name:</label>
                            <input type="text" class="form-control" placeholder="Client name" id="buyer_name" name="buyer_name" required>
                        </div>
                        <div class="form-group">
                            <label>Enter Price:</label>
                            <input type="number" class="form-control" placeholder="Enter Price" name="price" required>
                        </div>
                        <input type="hidden" name="game_id" id="game_id">
                        <input type="hidden" name="type" id="game_type">
                        <input type="hidden" name="platform" id="game_platform">
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" form="orderForm">Submit</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Account Details Modal -->
    <div class="modal fade" id="accountModal" tabindex="-1" role="dialog" aria-labelledby="accountModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="accountModalLabel">Account Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" data-bs-target="#accountModal"></button>
                </div>
                <div class="modal-body" id="accountModalBody">
                    <!-- Dynamic content for account details will go here -->
                    <div id="accountDetailsContainer">
                        <div>
                            <label class="flex-grow-1">Account Email:</label>
                            <div class="form-group d-flex align-items-center">
                                <input type="text" class="form-control flex-grow-2" id="accountEmail" readonly>
                                <button type="button" class="btn btn-outline-secondary ml-2" id="copyEmail">Copy</button>
                            </div>
                        </div>
                        <div>
                            <label class="flex-grow-1">Account Password:</label>
                            <div class="form-group d-flex align-items-center">
                                <input type="text" class="form-control flex-grow-2" id="accountPassword" readonly>
                                <button type="button" class="btn btn-outline-secondary ml-2" id="copyPassword">Copy</button>
                            </div>
                        </div>
                        <!-- Login code: one code is taken per primary/secondary/full sale (never for offline) -->
                        <div id="loginCodeContainer" style="display:none;">
                            <label class="flex-grow-1">Login Code:</label>
                            <div class="form-group d-flex align-items-center" id="loginCodeRow">
                                <input type="text" class="form-control flex-grow-2" id="accountLoginCode" readonly>
                                <button type="button" class="btn btn-outline-secondary ml-2" id="copyLoginCode">Copy</button>
                            </div>
                            <p class="text-danger small" id="noLoginCodeMessage" style="display:none;">No login codes left for this account.</p>
                            {{-- Same New Code flow as the sell log; shown for full account sales after checkout. --}}
                            @can('refetch-login-codes')
                                @php $loginCodeMax = \App\Services\AccountLoginCodeService::MAX_REFETCHES; @endphp
                                <button type="button" class="btn btn-info btn-sm fetch-login-code mt-1" id="modalFetchLoginCode"
                                    style="display:none;" data-order-id="" data-fetches="0" disabled>
                                    New Code (<span class="fetch-login-code-count">0</span>/{{ $loginCodeMax }})
                                </button>
                            @endcan
                        </div>
                    </div>
                    <!-- Seller Details -->
                    <div id="sellerDetailsContainer" style="display:none;">
                        <!-- Seller details will be dynamically added here -->
                    </div>
                    <div id="noAccountMessage" style="display:none;">
                        <p class="text-danger">Disabled or no available account with the required stock.</p>
                    </div>
                    <!-- New report form -->
                    <form id="reportForm">
                        <div class="form-group">
                            <label>Status:</label>
                            <div>
                                <input type="radio" name="status" value="has_problem" required> Has Problem
                                <input type="radio" name="status" value="needs_return" required> Needs Return
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="note">Note:</label>
                            <textarea class="form-control" name="note" rows="3" placeholder="Describe the issue"></textarea>
                        </div>
                        <input type="hidden" name="order_id" id="reportOrderId">
                        <button type="submit" class="btn btn-primary">Submit Report</button>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

@endsection

@push('js')
    <script src="{{ asset('assets/js/intlTelInput.min.js') }}"></script>
    <script src="{{ asset('assets/js/utils.js') }}"></script>
    <script>
        jQuery(document).ready(function ($) {
            let typingTimer; // Timer to delay the AJAX request
            const typingDelay = 300; // Delay in milliseconds (adjust as needed)
    
            $('#searchBox').on('input', function () {
                const query = $(this).val();
    
                if (query.length >= 3) {
                    clearTimeout(typingTimer); // Clear the timer
                    typingTimer = setTimeout(function () {
                        performSearch(query);
                    }, typingDelay);
                } else if (query === '') {
                    location.reload(); // Reload the page if the search is cleared
                }
            });
            let buyPhoneRequest = false;
            function lockBuyerNameFromPhone() {
                if (buyPhoneRequest) return;
                buyPhoneRequest = true;
                const query = (window.iti && typeof window.iti.getNumber === 'function')
                    ? window.iti.getNumber()
                    : $('#buyer_phone').val().trim();

                if (query.length > 0) {
                    $.ajax({
                        url: '{{ route("manager.buyer.name") }}',
                        type: 'GET',
                        data: { search: query },
                        dataType: 'json',
                        success: function (response) {
                            if (response.length > 0) {
                                // Known phone: name is fixed to the stored customer record.
                                $('#buyer_name').val(response[0].buyer_name).prop('readonly', true);
                            } else {
                                $('#buyer_name').val('').prop('readonly', false);
                            }
                        },
                        error: function (xhr) {
                            console.error(xhr.responseText);
                            $('#buyer_name').prop('readonly', false);
                        },
                        complete: function () {
                            buyPhoneRequest = false;
                        }
                    });
                } else {
                    $('#buyer_name').val('').prop('readonly', false);
                    buyPhoneRequest = false;
                }
            }
            $('#buyer_phone').on('focusout', lockBuyerNameFromPhone);
            $('#buyer_phone').on('input', function () {
                $('#buyer_name').prop('readonly', false);
            });
    
            function performSearch(query) {
                const url = @json($searchRoute);
    
                $.ajax({
                    url: url,
                    method: 'GET',
                    data: { query: query },
                    success: function (response) {
                        $('#gamesListings .row').html(response); // Replace the game cards with the filtered results
                    },
                    error: function (xhr) {
                        Swal.fire({
                            title: 'Error',
                            text: 'An error occurred while fetching the games.',
                            icon: 'error',
                            confirmButtonText: 'OK'
                        });
                    }
                });
            }
        });
    </script>
    

    <script>
        jQuery(document).ready(function($) {
            // Helper function for copying text to clipboard
            function copyToClipboard(selector) {
                // Get the element by selector
                const element = document.querySelector(selector);

                if (element) {
                    // Select the text content
                    element.select();
                    element.setSelectionRange(0, 99999); // For mobile compatibility

                    // Copy the text to the clipboard
                    document.execCommand("copy");

                    // Display success message using SweetAlert2
                    Swal.fire({
                        icon: "success",
                        title: "Copied!",
                        text: "Has been successfully copied to your clipboard.",
                        timer: 2000,
                        showConfirmButton: false,
                    });
                } else {
                // Display error message if element is not found
                Swal.fire({
                    icon: "error",
                    title: "Error",
                    text: "Unable to find the element to copy.",
                    timer: 2000,
                    showConfirmButton: false,
                });
                }
            }
            // Phone input for the current order
            const input = document.querySelector("#buyer_phone");
            const iti = window.intlTelInput(input, {
                initialCountry: "auto", // Automatically detect the user's country
                separateDialCode: true, // Show country code separately
                countrySearch: true, // Show country code separately
                preferredCountries: ["us", "gb", "eg"],
                allowDropdown: true,
                geoIpLookup: function(success, failure) {
                    // Automatically detect the user's country using an API
                    fetch("https://ipinfo.io/json", {mode: "cors"})
                    .then(response => response.json())
                    .then((response) => {
                        const countryCode = (response && response.country) ? response.country : "eg";
                        success(countryCode);
                    })
                    .catch(() => failure());
                }
            });
            // Expose intl-tel-input instance globally for other handlers
            window.iti = iti;

            // Validate phone number before creating an order
            function isValidPhoneNumberForOrder(itiInstance) {
                const phoneNumber = itiInstance.getNumber();
                const countryData = typeof itiInstance.getSelectedCountryData === 'function'
                    ? itiInstance.getSelectedCountryData()
                    : null;

                if (countryData && countryData.iso2 === 'sa') {
                    const digits = phoneNumber.replace(/\D/g, '');
                    if (/^9665\d{8}$/.test(digits)) {
                        return true;
                    }
                }

                return itiInstance.isValidNumber();
            }
            // Bootstrap instance for the game modal used to create orders
            var gameModal = new bootstrap.Modal(document.getElementById('gameModal'));
            let reportFormSubmitting = false;
            // Monitor changes in the report status radio buttons
            $('input[name="status"]').on('change', function () {
                // Check the selected value
                if ($(this).val() === 'has_problem') {
                    // Make the note field required
                    $('textarea[name="note"]').prop('required', true);
                } else {
                    // Make the note field optional
                    $('textarea[name="note"]').prop('required', false);
                }
            });

            // Trigger the change event on page load to handle default state
            $('input[name="status"]:checked').trigger('change');
            $(document).on('submit', '#reportForm', function(e) {
                e.preventDefault();
                if (reportFormSubmitting) return; // Prevent multiple submissions
                reportFormSubmitting = true; // Set flag before sending request

                var formData = $(this).serialize();

                $.ajax({
                    url: '/manager/reports/store',  // Change this to your actual report submission route
                    method: 'POST',
                    data: formData,
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'  // CSRF token for security
                    },
                    success: function(response) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Report Submitted!',
                            text: 'Your report has been successfully submitted.'
                        });
                        $('#accountModal').modal('hide');
                    },
                    error: function(xhr) {
                        Swal.fire({
                            icon: 'error',
                            title: 'Oops...',
                            text: 'An error occurred while submitting the report.'
                        });
                    },
                    complete: function() {
                        reportFormSubmitting = false; // Reset flag after request completes
                    }
                });
            });

            // Handle opening the modal and setting dynamic data
            $(document).on('click', '.open-modal', function() {
                var gameTitle = $(this).data('game-title');
                var gameId = $(this).data('game-id');
                var stock = $(this).data('stock');
                var type = $(this).data('type');
                var platform = $(this).data('platform'); 

                // Reset the order form fields when opening the modal
                var $orderForm = $('#orderForm');
                var $orderSubmitButton = $('button[form="orderForm"]');
                if ($orderForm.length) {
                    // Reset form values
                    $orderForm[0].reset();
                    // Ensure fields and submit button are enabled
                    $orderForm.find('input, button, select, textarea').prop('disabled', false);
                    $('#buyer_name').prop('readonly', false);
                }
                if ($orderSubmitButton.length) {
                    // Restore original text if it was changed previously
                    var originalText = $orderSubmitButton.data('original-text') || 'Submit';
                    $orderSubmitButton.prop('disabled', false).text(originalText);
                }

                // Reset the submission flag when the modal is opened
                orderFormSubmitting = false;

                // Set the modal title and hidden fields
                var platformLabel = (platform === 'xbox') ? 'Xbox' : ('PS' + platform);
                $('#gameModalLabel').text(gameTitle + ' (' + type + ' ' + platformLabel + ')');
                $('#game_id').val(gameId);
                $('#game_type').val(type);
                $('#game_platform').val(platform);

                // Show the modal
                $('#gameModal').modal('show');
            });
            let orderFormSubmitting = false; // Flag to prevent duplicate submissions
            // Prevent additional Enter key submissions once an order is already being processed
            $(document).on('keydown', '#orderForm', function(e) {
                if (orderFormSubmitting && e.key === 'Enter') {
                    e.preventDefault();
                }
            });
            // Handle form submission with AJAX
            $(document).on('submit', '#orderForm',function(e) {
                e.preventDefault();
                if (orderFormSubmitting) return; // Prevent multiple submissions
                orderFormSubmitting = true; // Set flag before sending request

                // Get the formatted phone number from intl-tel-input
                if (isValidPhoneNumberForOrder(iti)) {
                    var phoneNumber = iti.getNumber();  // Get the full international number
                    // Manually set the phone number value in the form data
                    var formData = $(this).serializeArray();  // Use serializeArray to manipulate the data
                    formData.forEach(function(item) {
                        if (item.name === "buyer_phone") {
                            item.value = phoneNumber;  // Replace buyer_phone value with the intl-tel-input number
                        }
                    });

                    var $orderForm = $('#orderForm');
                    var $orderSubmitButton = $('button[form="orderForm"]');

                    if ($orderSubmitButton.length) {
                        // Store original text once for later restoration
                        if (!$orderSubmitButton.data('original-text')) {
                            $orderSubmitButton.data('original-text', $orderSubmitButton.text());
                        }
                        // Disable submit button and show a loading state
                        $orderSubmitButton
                            .prop('disabled', true)
                            .html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Processing...');
                    }

                    if ($orderForm.length) {
                        // Disable form fields to prevent any further interaction while submitting
                        $orderForm.find('input, button, select, textarea').prop('disabled', true);
                    }

                    $.ajax({
                        url: '/manager/orders/store',  
                        method: 'POST',
                        data: formData,
                        headers: {
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'  
                        },
                        success: function(response) {
                            gameModal.hide();

                            // Check if the response contains account data
                            if (response.account_email && response.account_password) {
                                // Populate the account modal with account details
                                $('#accountEmail').val(response.account_email);
                                $('#accountPassword').val(response.account_password);

                                // Login code row only for sale types that deliver one
                                if (response.delivers_login_code) {
                                    var hasCode = !!response.login_code;
                                    $('#accountLoginCode').val(response.login_code || '');
                                    $('#loginCodeRow').toggleClass('d-none', !hasCode);
                                    $('#noLoginCodeMessage').toggle(!hasCode);
                                    $('#loginCodeContainer').show();

                                    // New Code on this modal for full account sales (same endpoint as the sell log).
                                    var $modalFetch = $('#modalFetchLoginCode');
                                    if ($modalFetch.length && response.sale_type === 'full' && response.can_refetch_login_code && response.order_id) {
                                        $modalFetch
                                            .attr('data-order-id', response.order_id)
                                            .attr('data-fetches', 0)
                                            .find('.fetch-login-code-count').text(0).end()
                                            .prop('disabled', false)
                                            .show();
                                    } else if ($modalFetch.length) {
                                        $modalFetch.hide().prop('disabled', true).attr('data-order-id', '').attr('data-fetches', 0);
                                    }
                                } else {
                                    $('#loginCodeContainer').hide();
                                    $('#modalFetchLoginCode').hide().prop('disabled', true);
                                }

                                $('#accountDetailsContainer').show();
                                $('#noAccountMessage').hide();

                                // Check for seller details and display them if available
                                if (response.message) {
                                    $('#sellerDetailsContainer').html(`
                                        <div class="alert alert-warning mt-3" role="alert">${response.message}</div>
                                    `).show();
                                } else {
                                    $('#sellerDetailsContainer').hide();
                                }
                            } else {
                                $('#accountDetailsContainer').hide();
                                $('#noAccountMessage').show();
                            }
                            // Set the order_id in the report form
                            if (response.order_id) {
                                $('#reportOrderId').val(response.order_id);
                            }
                            // Show the modal with account and seller details or the no account message
                            $('#accountModal').modal('show');
                        },
                        error: function(xhr) {
                            console.log(xhr);
                            let errorMessage = 'An error occurred while creating the order.';
                            if (xhr.responseJSON && xhr.responseJSON.message) {
                                errorMessage = xhr.responseJSON.message;
                            } else if (xhr.status === 403) {
                                errorMessage = 'You do not have permission to create sales. Ask an admin to enable Manage Sell Log for your role.';
                            } else if (xhr.status === 429) {
                                errorMessage = 'Too many sell attempts. Wait a moment and try again.';
                            }

                            const isDuplicateOrder = xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.duplicate;

                            Swal.fire({
                                title: isDuplicateOrder ? 'Duplicate Order' : 'Error',
                                text: errorMessage,
                                icon: isDuplicateOrder ? 'warning' : 'error',
                                confirmButtonText: 'OK'
                            });
                            
                            // Only allow retry for non-duplicate errors
                            if (!isDuplicateOrder) {
                                orderFormSubmitting = false;

                                if ($orderForm.length) {
                                    $orderForm.find('input, button, select, textarea').prop('disabled', false);
                                }

                                if ($orderSubmitButton.length) {
                                    var originalText = $orderSubmitButton.data('original-text') || 'Submit';
                                    $orderSubmitButton.prop('disabled', false).text(originalText);
                                }
                            }
                        }
                    });
                } else {
                    Swal.fire({
                        title: 'Invalid Phone Number',
                        text: 'Please enter a valid phone number.',
                        icon: 'error',
                        confirmButtonText: 'OK'
                    });
                    // Re-enable the form for correction when phone number is invalid
                    orderFormSubmitting = false; // Reset flag after request completes
                    var $orderForm = $('#orderForm');
                    var $orderSubmitButton = $('button[form="orderForm"]');
                    if ($orderForm.length) {
                        $orderForm.find('input, button, select, textarea').prop('disabled', false);
                    }
                    if ($orderSubmitButton.length) {
                        var originalText = $orderSubmitButton.data('original-text') || 'Submit';
                        $orderSubmitButton.prop('disabled', false).text(originalText);
                    }
                }
            });


            // Copy functionality for both email and password fields
            $('#copyEmail').on('click', function() {
                copyToClipboard('#accountEmail');
            });

            $('#copyPassword').on('click', function() {
                copyToClipboard('#accountPassword');
            });

            $('#copyLoginCode').on('click', function() {
                copyToClipboard('#accountLoginCode');
            });

            // Confirmation before closing the accountModal
            $(document).on('hide.bs.modal', '#accountModal',function (e) {
                e.preventDefault(); // Prevent the modal from closing automatically

                Swal.fire({
                    title: 'Are you sure?',
                    text: "Do you really want to close the account details?",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, close it!',
                    cancelButtonText: 'No, keep it open'
                }).then((result) => {
                    if (result.isConfirmed) {
                        // If confirmed, hide the modal and reload the page
                        $('#accountModal').modal('hide');
                        location.reload();
                    }
                });
            });

        });
    </script>
    @include('manager.partials.order_login_code_js')
@endpush
