@extends('layouts.site')
@section('title', 'Trucking from Georgetown, Ontario')
@section('content')
<section class="hero">
    <div class="wrap hero-inner">
        <div>
            <p class="eyebrow">ROSEWELL LOGISTICS INC. · GEORGETOWN, ONTARIO</p>
            <h1>Freight on time, <span>every time.</span></h1>
            <p>Rosewell Logistics moves full truckloads, partial loads and tailgate deliveries from our base in Georgetown, Ontario. Call dispatch and talk to a person who knows where your load is.</p>
            <div class="hero-actions"><a class="btn" href="{{ route('quote.create') }}">Request a quote</a><a class="btn alt" href="tel:+19057669401">905 766 9401</a></div>
        </div>
        <svg class="road" viewBox="0 0 300 330" role="img" aria-label="Road curving into the distance">
            <path d="M20 320 C70 230 150 250 135 150 C128 100 150 60 160 20 L200 20 C200 70 190 110 205 150 C225 230 270 250 285 320Z" fill="#2a2d34"/>
            <path d="M152 320 C150 240 165 215 168 150 C171 100 176 60 180 20" fill="none" stroke="#fff" stroke-width="5" class="dash"/>
            <path d="M20 320 C70 230 150 250 135 150 C128 100 150 60 160 20" fill="none" stroke="#c8102e" stroke-width="5"/>
            <path d="M285 320 C270 250 225 230 205 150 C190 110 200 70 200 20" fill="none" stroke="#b9bcc3" stroke-width="5"/>
        </svg>
    </div>
</section>
<div class="band"><div class="wrap band-inner">
    <div><b>FTL tri-axle</b><span>Full truckloads</span></div>
    <div><b>LTL</b><span>Less-than-truckload</span></div>
    <div><b>Straight truck</b><span>With tailgate</span></div>
    <div><b>CVOR 214-937-338</b><span>WSIB 9636622</span></div>
</div></div>
<section class="section"><div class="wrap">
    <h2>Why shippers call us back</h2>
    <div class="grid three">
        <article class="card red"><h3>Direct dispatch</h3><p>Phone or email dispatch and get a confirmed load, not a ticket number.</p></article>
        <article class="card red"><h3>Confirmations in writing</h3><p>Every confirmed load can be sent by email with pickup, delivery and rate details, plus a calendar entry for the work date.</p></article>
        <article class="card red"><h3>Licensed and insured</h3><p>Operating under CVOR 214-937-338 with WSIB coverage, so your freight is in compliant hands.</p></article>
    </div>
</div></section>
@endsection
