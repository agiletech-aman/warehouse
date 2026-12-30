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

        <div class="table-responsive">
            <table id="fnsDetections02Table" class="table table-hover align-middle mb-0 w-100">
                <thead>
                    <tr>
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

        window.fnsDetectionFilters.bind(table);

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
