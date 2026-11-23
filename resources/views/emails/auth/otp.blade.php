@extends('emails.layouts.hillnest')

@section('content')
    @include('emails.partials.eyebrow', ['label' => 'Sign-in code'])

    @include('emails.partials.heading', ['text' => 'Your Hillnest code'])

    @include('emails.partials.lede', ['text' => 'Enter this code on the Hillnest page to continue. It works once and expires in '.$minutes.' minutes.'])

    <p style="margin:26px 0 0;padding:18px 12px;border:1px dashed #C9973A;border-radius:14px;background:#FBF6EC;text-align:center;font-family:'Courier New',Courier,monospace;font-size:34px;font-weight:700;letter-spacing:10px;color:#1E3B2F;">{{ $code }}</p>

    @include('emails.partials.note', ['text' => 'Hillnest will never ask you for this code by phone or chat. If you did not try to sign in, you can safely ignore this email.'])
@endsection
