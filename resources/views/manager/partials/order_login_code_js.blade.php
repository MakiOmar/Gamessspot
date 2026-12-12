{{-- Click handler for .fetch-login-code (see order_login_code_button.blade.php). --}}
<script>
    jQuery(function($) {
        const maxFetches = {{ \App\Services\AccountLoginCodeService::MAX_REFETCHES }};
        const inFlight = {};

        function buttonsFor(orderId) {
            return $('.fetch-login-code[data-order-id="' + orderId + '"]');
        }

        // Keep every copy of the button (desktop row and mobile detail row) in sync with the stored count.
        function syncButtons(orderId, fetches) {
            buttonsFor(orderId).attr('data-fetches', fetches)
                .find('.fetch-login-code-count').text(fetches);
        }

        function release(orderId) {
            delete inFlight[orderId];
            buttonsFor(orderId).each(function() {
                $(this).prop('disabled', parseInt($(this).attr('data-fetches'), 10) >= maxFetches);
            });
        }

        function showCode(code, fetches) {
            Swal.fire({
                title: 'New login code',
                text: (maxFetches - fetches) + ' of ' + maxFetches + ' new codes left for this order.',
                input: 'text',
                inputValue: code,
                inputAttributes: { readonly: 'readonly' },
                icon: 'success',
                showCancelButton: true,
                confirmButtonText: 'Copy',
                cancelButtonText: 'Close',
                preConfirm: function() {
                    const input = Swal.getInput();
                    input.select();
                    input.setSelectionRange(0, 99999);
                    document.execCommand('copy');
                    Swal.showValidationMessage('Copied to your clipboard.');
                    return false;
                }
            });
        }

        $(document).on('click', '.fetch-login-code', function(e) {
            e.preventDefault();

            const orderId = $(this).attr('data-order-id');
            const fetches = parseInt($(this).attr('data-fetches'), 10);

            // Set synchronously, so a rapid second click cannot open another dialog or request.
            if (inFlight[orderId] || fetches >= maxFetches) {
                return;
            }
            inFlight[orderId] = true;
            buttonsFor(orderId).prop('disabled', true);

            Swal.fire({
                title: 'Fetch a new login code?',
                text: 'The code is removed from the account. ' + (maxFetches - fetches) + ' left for this order.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Yes, fetch it',
                cancelButtonText: 'Cancel'
            }).then(function(result) {
                if (!result.isConfirmed) {
                    release(orderId);
                    return;
                }

                $.ajax({
                    url: "{{ route('manager.orders.login-code.refetch') }}",
                    method: 'POST',
                    data: {
                        _token: "{{ csrf_token() }}",
                        order_id: orderId,
                        expected_fetches: fetches
                    },
                    success: function(response) {
                        syncButtons(orderId, response.fetches);
                        // Sale modal: keep the login code field in sync when fetching from there.
                        if ($('#accountLoginCode').length) {
                            $('#accountLoginCode').val(response.login_code);
                            $('#loginCodeRow').removeClass('d-none');
                            $('#noLoginCodeMessage').hide();
                        }
                        showCode(response.login_code, response.fetches);
                    },
                    error: function(xhr) {
                        const body = xhr.responseJSON || {};
                        if (typeof body.fetches === 'number') {
                            syncButtons(orderId, body.fetches);
                        }
                        Swal.fire('Could not fetch a code', body.message || 'An error occurred while processing your request.', 'error');
                    },
                    complete: function() {
                        release(orderId);
                    }
                });
            });
        });
    });
</script>
