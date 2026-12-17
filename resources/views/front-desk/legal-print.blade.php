<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>Legal Mail / Packages</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm;
        }

        body {
            font-family: Arial, sans-serif;
            font-size: 9px;
            margin: 10px;
        }

        h1 {
            font-size: 13px;
            text-align: center;
            margin-bottom: 0;
            font-weight: bold;
            text-transform: uppercase;
        }

        .sub-header {
            font-size: 11px;
            text-align: center;
            margin: 2px 0 4px 0;
            text-transform: uppercase;
        }

        .meta {
            font-size: 9px;
            text-align: center;
            color: #333;
            margin: 0 0 12px 0;
        }

        h2 {
            font-size: 11px;
            margin: 15px 0 5px 0;
            padding: 6px;
            background: #e5e5e5;
            border: 1px solid #999;
            text-transform: uppercase;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            table-layout: fixed;
        }

        thead {
            display: table-header-group;
        }

        th,
        td {
            border: 1px solid #666;
            padding: 3px 4px;
            vertical-align: top;
            font-size: 8px;
            text-transform: uppercase;
        }

        th {
            background: #ddd;
            font-weight: bold;
            text-align: center;
            font-size: 8px;
        }

        td {
            word-wrap: break-word;
        }

        .status-collected {
            color: #1a7f37;
            font-weight: bold;
        }

        .status-pending {
            color: #a16207;
            font-weight: bold;
        }

        .passed-by {
            color: #555;
            font-weight: normal;
        }

        .no-items {
            color: #999;
            font-size: 11px;
            text-align: center;
            padding: 20px 0;
            text-transform: uppercase;
        }

        .print-bar {
            text-align: right;
            margin-bottom: 8px;
        }

        .print-bar button {
            font-size: 12px;
            padding: 6px 14px;
            cursor: pointer;
        }

        @media print {
            .print-bar {
                display: none;
            }
            body {
                margin: 0;
            }
        }
    </style>
</head>

<body>
    <div class="print-bar">
        <button onclick="window.print()">🖨️ Print</button>
    </div>

    <h1>Asian International Arbitration Centre | Operations Department</h1>
    <p class="sub-header">Legal Mail / Packages</p>
    <p class="meta">
        Printed: {{ now()->format('d/m/Y H:i') }}
        @if(!empty($filterSummary))
            &nbsp;|&nbsp; {{ implode(' | ', $filterSummary) }}
        @else
            &nbsp;|&nbsp; All items
        @endif
    </p>

    @foreach($batchLabels as $num => $time)
        @php $batchItems = $itemsByBatch[$num] ?? collect(); @endphp
        @if($batchItems->isNotEmpty())
            <h2>Batch {{ $num }} ({{ $time }})</h2>
            <table>
                <thead>
                    <tr>
                        <th style="width:4%">#</th>
                        <th style="width:11%">Date</th>
                        <th style="width:22%">From</th>
                        <th style="width:22%">To</th>
                        <th style="width:15%">Doc Type</th>
                        <th style="width:13%">Matter</th>
                        <th style="width:13%">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($batchItems as $i => $item)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ $item->date_received?->format('d/m/y') }}</td>
                            <td>{{ $item->contact?->name ?? '-' }}</td>
                            <td>{{ $item->address_to }}</td>
                            <td>{{ is_array($item->doc_type) ? implode(', ', $item->doc_type) : ($item->doc_type ?? '-') }}</td>
                            <td>{{ $item->matter?->name ?? '-' }}</td>
                            <td>
                                @if($item->collected_by)
                                    <span class="status-collected">Collected by {{ $item->collectedBy?->name ?? '-' }}</span>
                                    @if($item->collected_at)
                                        <br><span class="passed-by">· {{ $item->collected_at->format('d/m/y H:i') }}</span>
                                    @endif
                                @else
                                    <span class="status-pending">Pending Collection</span>
                                    @if($item->passedBy)
                                        <br><span class="passed-by">by {{ $item->passedBy->name }}@if($item->passed_at) · {{ $item->passed_at->format('d/m/y H:i') }}@endif</span>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endforeach

    @php $noBatch = $itemsByBatch[0] ?? collect(); @endphp
    @if($noBatch->isNotEmpty())
        <h2>No Batch</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:4%">#</th>
                    <th style="width:11%">Date</th>
                    <th style="width:22%">From</th>
                    <th style="width:22%">To</th>
                    <th style="width:15%">Doc Type</th>
                    <th style="width:13%">Matter</th>
                    <th style="width:13%">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($noBatch as $i => $item)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $item->date_received?->format('d/m/y') }}</td>
                        <td>{{ $item->contact?->name ?? '-' }}</td>
                        <td>{{ $item->address_to }}</td>
                        <td>{{ is_array($item->doc_type) ? implode(', ', $item->doc_type) : ($item->doc_type ?? '-') }}</td>
                        <td>{{ $item->matter?->name ?? '-' }}</td>
                        <td>
                            @if($item->collected_by)
                                <span class="status-collected">Collected by {{ $item->collectedBy?->name ?? '-' }}</span>
                                @if($item->collected_at)
                                    <br><span class="passed-by">· {{ $item->collected_at->format('d/m/y H:i') }}</span>
                                @endif
                            @else
                                <span class="status-pending">Pending Collection</span>
                                @if($item->passedBy)
                                    <br><span class="passed-by">by {{ $item->passedBy->name }}@if($item->passed_at) · {{ $item->passed_at->format('d/m/y H:i') }}@endif</span>
                                @endif
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if($items->isEmpty())
        <p class="no-items">No items found for the selected filters.</p>
    @endif

    <script>
        window.addEventListener('load', function () {
            window.print();
        });
    </script>
</body>

</html>
