{{-- Branded error page (go-live to-do U8; 05-10) --}}
@extends('errors.xl')

@section('code', '400')
@section('title', 'Bad request')
@section('message', 'The request could not be understood. Go back, check what you entered and try again.')
