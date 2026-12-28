{{--
    The shell of every bill print (context/plans/035 and 089): the page setup, the screen toolbar and the two places
    a print fills in. It holds nothing of any company. Each print view extends this and carries all of its own CSS,
    header, table, totals and signatures, so a change to the content of one never reaches another.

    The page setup is the one of the Renata print, for every print: A4, 44 mm on top for the pre-printed company pad
    (the same on every page), 19 mm below, and the sheet 527.34 pt wide on paper. A print only gives the width of its
    sheet in `sheetWidth`, and the sheet is scaled to fit. No print sets a page rule or a zoom of its own.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>@yield('title')</title>
@php($sheetWidth = (float) $__env->yieldContent('sheetWidth', 561))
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

/* Page setup */
@page { size: A4 portrait; margin: 44mm 5.6mm 19mm 8.4mm; }
.on-pad { width: {{ $sheetWidth }}pt; zoom: {{ round(527.34 / $sheetWidth, 3) }}; }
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

<div class="on-pad">
@yield('content')
</div>

</body>
</html>
