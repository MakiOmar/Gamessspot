@extends('layouts.admin')
@push('css')
<link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
@endpush

@push('js')
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
@endpush

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Cards List</h1>
        <button type="button" class="btn btn-primary" onclick="openCreateCardModal()">
            Add New Card
        </button>
    </div>

    <!-- Table listing the cards -->
    <table class="table table-bordered table-striped cards-table-responsive">
        <thead>
            <tr>
                <th>Category Name</th>
                <th>Card Code</th>
                <th>Card Cost</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($cards as $card)
                <tr>
                    <td>{{ $card->category->name ?? 'N/A' }}</td>
                    <td>{{ $card->code }}</td>
                    <td>${{ number_format($card->cost, 2) }}</td>
                    <td>
                        @if($card->status)
                            <span class="badge bg-success">Active</span>
                        @else
                            <span class="badge bg-secondary">Sold</span>
                        @endif
                    </td>
                    <td>
                        <button type="button" class="btn btn-warning btn-sm" onclick="openEditCardModal({{ $card->id }})">Edit</button>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="text-center">No cards available.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<!-- Add / Edit Card Modal -->
<div class="modal fade" id="cardModal" tabindex="-1" aria-labelledby="cardModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="cardModalLabel">Add New Card</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="cardForm">
                    @csrf
                    <input type="hidden" id="cardId" name="card_id" value="">
                    <div class="mb-3">
                        <label for="code" class="form-label">Card Code</label>
                        <input type="text" class="form-control" id="code" name="code" required>
                    </div>
                    <div class="mb-3">
                        <label for="cost" class="form-label">Card Cost</label>
                        <input type="number" class="form-control" id="cost" name="cost" step="0.01" required>
                    </div>
                    <div class="mb-3">
                        <label for="card_category_id" class="form-label">Category</label>
                        <select class="form-control" id="card_category_id" name="card_category_id" required>
                            <option value="">Select Category</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="submitCardForm()">Save Card</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('js')
<script>
    $(document).ready(function () {
        const table = $('.cards-table-responsive').DataTable({
            responsive: false,
            autoWidth: false,
            pageLength: 10,
            language: {
                search: "🔍 Search:",
                lengthMenu: "Show _MENU_ entries",
                info: "Showing _START_ to _END_ of _TOTAL_ cards",
                paginate: {
                    next: "Next",
                    previous: "Previous"
                },
                zeroRecords: "No matching cards found"
            }
        });

        // تفعيل ميزة الأعمدة المخفية
        $('.cards-table-responsive').mobileTableToggle({
            maxVisibleCols: 2
        });

        // إعادة تفعيل الميزة عند كل redraw
        table.on('draw', function () {
            $('.cards-table-responsive').mobileTableToggle({
                maxVisibleCols: 2
            });
        });
    });
</script>
@endpush


@push('js')
<script>
    function openCreateCardModal() {
        document.getElementById('cardForm').reset();
        document.getElementById('cardId').value = '';
        document.getElementById('cardModalLabel').innerText = 'Add New Card';
        new bootstrap.Modal(document.getElementById('cardModal')).show();
    }

    function openEditCardModal(id) {
        fetch(`/manager/cards/${id}/edit`, {
            headers: { 'Accept': 'application/json' }
        })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Failed to load card');
                }
                return response.json();
            })
            .then(data => {
                document.getElementById('cardId').value = data.id;
                document.getElementById('code').value = data.code;
                document.getElementById('cost').value = data.cost;
                document.getElementById('card_category_id').value = data.card_category_id;
                document.getElementById('cardModalLabel').innerText = 'Edit Card';
                new bootstrap.Modal(document.getElementById('cardModal')).show();
            })
            .catch(error => {
                Swal.fire({
                    icon: 'error',
                    title: 'Error!',
                    text: 'Failed to load card details. Please try again later.'
                });
                console.error('Error:', error);
            });
    }

    function submitCardForm() {
        let formData = new FormData(document.getElementById('cardForm'));
        let cardId = document.getElementById('cardId').value;
        let url = cardId ? `/manager/cards/${cardId}` : "{{ route('cards.store') }}";
        let method = cardId ? 'PUT' : 'POST';

        if (cardId) {
            formData.append('_method', method);
        }

        jQuery.ajax({
            url: url,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json',
            },
            success: function(data) {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Success!',
                        text: data.message,
                        showConfirmButton: false,
                        timer: 1500
                    });
                    jQuery('#cardModal').modal('hide');
                    location.reload();
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error!',
                        text: data.message || 'Failed to save card. Please try again.'
                    });
                }
            },
            error: function(xhr, status, error) {
                let message = 'An unexpected error occurred. Please try again later.';
                if (xhr.responseJSON) {
                    if (xhr.responseJSON.message) {
                        message = xhr.responseJSON.message;
                    } else if (xhr.responseJSON.errors) {
                        message = Object.values(xhr.responseJSON.errors).flat()[0] || message;
                    }
                }
                Swal.fire({
                    icon: 'error',
                    title: 'Error!',
                    text: message
                });
                console.error('Error:', error);
            }
        });
    }
</script>

@endpush