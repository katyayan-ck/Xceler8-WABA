{{-- Branded error page (go-live to-do U8; fallback for any other 4xx, 05-10) --}}
@extends('errors.xl')

@section('code', $exception->getStatusCode())
@section('title', 'Request not completed')
@section('message', 'This request could not be completed. Go back and try again; if it keeps happening, use Help → Still need help.')
