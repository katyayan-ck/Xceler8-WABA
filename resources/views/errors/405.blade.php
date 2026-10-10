{{-- Branded error page (go-live to-do U8; 05-10) --}}
@extends('errors.xl')

@section('code', '405')
@section('title', 'Action not allowed here')
@section('message', 'This address does not accept that kind of request. Use the buttons and links on the screen instead of a typed or bookmarked link.')
