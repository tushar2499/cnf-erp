<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>User Activity Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color: #1e293b; }
        h1 { font-size: 13px; margin: 0 0 2px; }
        p { margin: 0 0 8px; color: #64748b; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 3px 4px; text-align: left; vertical-align: top; word-wrap: break-word; }
        th { background: #1e293b; color: #fff; }
    </style>
</head>
<body>
    <h1>User Activity Report</h1>
    <p>{{ $filters['from_date'] }} to {{ $filters['to_date'] }}</p>
    <table>
        <thead>
            <tr>
                @foreach($headings as $heading)
                    <th>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $row)
                <tr>
                    @foreach($row as $value)
                        <td>{{ $value }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
