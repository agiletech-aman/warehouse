@extends('layouts.app')

@section('page-title', 'FNS Detections 02')

@section('content')
<div class="content-shell">
    <div class="card border-0 shadow-sm p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h3 class="mb-1">FNS Detections 02</h3>
                <p class="text-muted mb-0">Monitor detections stored in the FNS 02 table.</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a id="fnsDetectionsExport" href="{{ route('fns-detections02.export') }}" class="btn btn-outline-primary rounded-pill px-3">
                    Export
                </a>
                <a href="{{ route('fns-detections02.locations') }}" class="btn btn-primary rounded-pill px-3">
                    Detection Locations
                </a>
            </div>
        </div>

        @include('fns-detections.partials.filters')

        <div id="fns02CopyBar" class="d-none align-items-center justify-content-between gap-2 bg-light border rounded-3 px-3 py-2 mb-3">
            <span class="fw-semibold"><span id="fns02SelectedCount">0</span> detection(s) selected</span>
            <div class="d-flex gap-2">
                <button type="button" id="fns02ClearSelection" class="btn btn-outline-secondary btn-sm rounded-pill px-3">Clear</button>
                <button type="button" id="fns02CopyTo03" class="btn btn-primary btn-sm rounded-pill px-3">Copy selected to FNS 03</button>
            </div>
        </div>
        <div id="fns02CopyFeedback" class="d-none mb-3" role="status" aria-live="polite"></div>
        <input type="hidden" id="fns02CopyCsrfToken" value="{{ csrf_token() }}">

        <div class="table-responsive">
            <table id="fnsDetections02Table" class="table table-hover align-middle mb-0 w-100">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 40px;">
                            <input type="checkbox" class="form-check-input" id="fns02SelectAll" aria-label="Select all detections on this page">
                        </th>
                        <th>Name</th>
                        <th>Camera IP</th>
                        <th>Warehouse</th>
                        <th>Godown / Compartment</th>
                        <th>Detection</th>
                        <th>Confidence</th>
                        <th>Snapshot</th>
                        <th>Bounding Box</th>
                        <th>Detected At</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="detectionSnapshotModal" tabindex="-1" aria-labelledby="detectionSnapshotModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content border-0 bg-dark">
            <div class="modal-header border-0 text-white">
                <h5 class="modal-title" id="detectionSnapshotModalLabel">Detection Snapshot</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center pt-0">
                <img id="detectionSnapshotModalImage" src="" alt="Detection snapshot" class="img-fluid rounded" style="max-height: calc(100vh - 150px);">
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
@include('fns-detections.partials.filters-script')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const escapeText = function (value) {
            const displayValue = value === null || value === undefined || value === '' ? '-' : value;
            return $('<div>').text(displayValue).html();
        };

        const renderSnapshot = function (value, type) {
            if (!value) {
                return '-';
            }

            const snapshotUrl = String(value);

            // image_base64 is a data: URI built by the server; anything else must be an http(s) URL.
            if (!snapshotUrl.startsWith('data:image/')) {
                try {
                    const parsedUrl = new URL(snapshotUrl, window.location.origin);

                    if (!['http:', 'https:'].includes(parsedUrl.protocol)) {
                        return '-';
                    }
                } catch (error) {
                    return '-';
                }
            }

            if (type !== 'display') {
                return snapshotUrl;
            }

            const escapedUrl = escapeText(snapshotUrl);

            return '<button type="button" class="js-detection-snapshot border-0 bg-transparent p-0" '
                + 'data-image-url="' + escapedUrl + '" aria-label="View detection snapshot">'
                + '<img src="' + escapedUrl + '" alt="Detection snapshot" class="img-thumbnail" '
                + 'style="width: 100px; height: 70px; object-fit: cover;">'
                + '</button>';
        };

        const selectedDetections = new Set();
        const tableElement = document.getElementById('fnsDetections02Table');
        const selectAll = document.getElementById('fns02SelectAll');
        const copyBar = document.getElementById('fns02CopyBar');
        const copyButton = document.getElementById('fns02CopyTo03');
        const copyFeedback = document.getElementById('fns02CopyFeedback');
        const pageCheckboxes = function () {
            return Array.from(tableElement.querySelectorAll('tbody .fns02-detection-select'));
        };
        const refreshSelection = function () {
            const count = selectedDetections.size;
            document.getElementById('fns02SelectedCount').textContent = count;
            copyBar.classList.toggle('d-none', count === 0);
            copyBar.classList.toggle('d-flex', count > 0);

            const boxes = pageCheckboxes();
            const checked = boxes.filter(function (box) { return box.checked; }).length;
            selectAll.checked = boxes.length > 0 && checked === boxes.length;
            selectAll.indeterminate = checked > 0 && checked < boxes.length;
        };

        tableElement.addEventListener('change', function (event) {
            const box = event.target;
            if (!box.classList || !box.classList.contains('fns02-detection-select')) {
                return;
            }

            box.checked ? selectedDetections.add(box.value) : selectedDetections.delete(box.value);
            refreshSelection();
        });

        selectAll.addEventListener('click', function (event) {
            event.stopPropagation();
        });
        selectAll.addEventListener('change', function () {
            pageCheckboxes().forEach(function (box) {
                box.checked = selectAll.checked;
                selectAll.checked ? selectedDetections.add(box.value) : selectedDetections.delete(box.value);
            });
            refreshSelection();
        });
        document.getElementById('fns02ClearSelection').addEventListener('click', function () {
            selectedDetections.clear();
            pageCheckboxes().forEach(function (box) { box.checked = false; });
            refreshSelection();
        });

        const table = window.initWarehouseDataTable('#fnsDetections02Table', {
            processing: true,
            serverSide: true,
            paging: true,
            info: true,
            pageLength: 10,
            order: [],
            language: {
                search: 'Search detections:'
            },
            ajax: {
                url: '{{ route('fns-detections02.data') }}',
                data: function (params) {
                    Object.assign(params, window.fnsDetectionFilters.values());
                }
            },
            columns: [
                {
                    data: 'id',
                    orderable: false,
                    searchable: false,
                    className: 'text-center',
                    render: function (value, type, row) {
                        if (!value || row.source === 'external') {
                            return '';
                        }

                        const id = String(value);
                        const checked = selectedDetections.has(id) ? ' checked' : '';
                        return '<input type="checkbox" class="form-check-input fns02-detection-select" value="'
                            + escapeText(id) + '"' + checked + ' aria-label="Select detection">';
                    }
                },
                { data: 'name', render: escapeText },
                { data: 'camera_ip', render: escapeText },
                { data: 'warehouse_name', render: escapeText },
                { data: 'location', render: escapeText },
                {
                    data: 'detection_type',
                    render: function (value) {
                        const type = String(value || 'unknown').toLowerCase();
                        const badgeClass = ['fire', 'weapon', 'intrusion'].includes(type)
                            ? 'bg-danger'
                            : (type === 'smoke' ? 'bg-warning text-dark' : 'bg-primary');

                        return '<span class="badge ' + badgeClass + '">' + escapeText(
                            type.charAt(0).toUpperCase() + type.slice(1)
                        ) + '</span>';
                    }
                },
                {
                    data: 'confidence',
                    render: function (value) {
                        return (value === null || value === '-') ? '-' : escapeText(value) + '%';
                    }
                },
                {
                    data: 'image_base64',
                    orderable: false,
                    searchable: false,
                    render: function (value, type, row) {
                        // History API rows only ever use image_base64; their http URL is never loaded.
                        return renderSnapshot(row.source === 'external' ? value : row.snapshot_url, type);
                    }
                },
                { data: 'bounding_box', render: escapeText },
                { data: 'detected_at', render: escapeText }
            ]
        });

        table.on('draw', refreshSelection);
        window.fnsDetectionFilters.bind(table);

        copyButton.addEventListener('click', async function () {
            if (selectedDetections.size === 0) {
                return;
            }

            copyButton.disabled = true;
            copyButton.textContent = 'Copying...';
            copyFeedback.className = 'd-none mb-3';

            try {
                const response = await fetch('{{ route('fns-detections02.copy-to-03') }}', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.getElementById('fns02CopyCsrfToken').value
                    },
                    body: JSON.stringify({ ids: Array.from(selectedDetections) })
                });
                const result = await response.json();

                if (!response.ok) {
                    const validationMessage = result.errors
                        ? Object.values(result.errors).flat()[0]
                        : null;
                    throw new Error(validationMessage || result.message || 'Could not copy detections to FNS 03.');
                }

                copyFeedback.textContent = result.message;
                copyFeedback.className = 'alert alert-success mb-3';
                selectedDetections.clear();
                refreshSelection();
                table.ajax.reload(null, false);
            } catch (error) {
                copyFeedback.textContent = error.message || 'Could not copy detections to FNS 03.';
                copyFeedback.className = 'alert alert-danger mb-3';
            } finally {
                copyButton.disabled = false;
                copyButton.textContent = 'Copy selected to FNS 03';
            }
        });

        $('#fnsDetections02Table').on('click', '.js-detection-snapshot', function () {
            const modalImage = document.getElementById('detectionSnapshotModalImage');
            modalImage.src = this.getAttribute('data-image-url');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('detectionSnapshotModal')).show();
        });

        document.getElementById('detectionSnapshotModal').addEventListener('hidden.bs.modal', function () {
            document.getElementById('detectionSnapshotModalImage').src = '';
        });

    });
</script>
@endsection
