{{-- Branded error page (go-live to-do U8; 05-10) --}}
@extends('errors.xl')

@section('code', '413')
@section('title', 'File too large')
@section('message', 'The upload is bigger than the server accepts. Pick a smaller file, or split it, and try again.')
