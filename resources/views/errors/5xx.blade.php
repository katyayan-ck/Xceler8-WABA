{{-- Branded error page (go-live to-do U8; fallback for any other 5xx, 05-10) --}}
@extends('errors.xl')

@section('code', $exception->getStatusCode())
@section('title', 'Server error')
@section('message', 'The server could not complete this request. It has been logged; please try again in a moment.')
@section('reference', \App\Support\ErrorRef::get())
