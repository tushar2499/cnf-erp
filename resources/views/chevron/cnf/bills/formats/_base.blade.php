{{--
    The shell of every bill print format (context/plans/035): the page, the screen toolbar and the two places a
    format fills in. It holds nothing of any company. Each format view extends this and carries all of its own
    CSS, header, table, totals and signatures, so a change to one format never reaches another.

    A format sets its own page margins in its `styles` section. The top margin leaves the room of the
    pre-printed company pad, the same on every page.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>@yield('title')</title>
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
body { background: #fff; color: #000; -webkit-print-color-adjust: exact; print-color-adjust: exact; }

/* Screen toolbar, hidden when printing */
.no-print {
    padding: 8px 16px;
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
    background: #f1f5f9;
    border-bottom: 1px solid #cbd5e1;
    font-family: Arial, sans-serif;
}
.no-print button {
    padding: 5px 20px;
    font-size: 12px;
    cursor: pointer;
    border-radius: 4px;
    font-weight: 600;
}
.btn-print { background: #1a4a6b; color: #fff; border: 1px solid #1a4a6b; }
.btn-back  { background: #fff;    color: #374151; border: 1px solid #9ca3af; }
.btn-print:focus-visible, .btn-back:focus-visible { outline: 2px solid #1a4a6b; outline-offset: 2px; }

/* Print format dropdown of the toolbar */
.format-picker { display: flex; align-items: center; gap: 6px; margin-left: 8px; }
.format-picker label { font-size: 12px; font-weight: 600; color: #374151; }
.format-picker select {
    padding: 4px 8px;
    font-size: 12px;
    font-family: Arial, sans-serif;
    color: #111827;
    background: #fff;
    border: 1px solid #9ca3af;
    border-radius: 4px;
    cursor: pointer;
    max-width: 240px;
}
.format-picker select:focus-visible { outline: 2px solid #1a4a6b; outline-offset: 2px; }

@page { size: A4 portrait; }
@media print {
    .no-print { display: none !important; }
}
</style>
@yield('styles')
</head>
<body>

<div class="no-print">
    <button type="button" class="btn-print" onclick="window.print()">&#128424;&nbsp; Print</button>
    <button type="button" class="btn-back" onclick="window.close()">&#10005;&nbsp; Close</button>
    @include('chevron.cnf.bills._format-picker')
</div>

@yield('content')

</body>
</html>
