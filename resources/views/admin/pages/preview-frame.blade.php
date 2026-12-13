{{--
This file is part of Dixlase Pages.

Copyright (C) 2026 exc-D inc. and Dixlase contributors
https://exc-d.com

Dixlase Pages is dual-licensed. You may use this file under either:

  (a) the GNU General Public License version 3 or later, as published
      by the Free Software Foundation; or

  (b) a commercial license agreement obtained from exc-D inc.

Unless you have entered into a commercial license agreement, this
file is governed by the GPL terms below.

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 3 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program. If not, see <https://www.gnu.org/licenses/>.
--}}

@extends('themes::layouts.preview')

@section('title', ' - ' . ($page->title ?? ''))

@section('content')
<div class="dixlase-page">
    <div class="container mx-auto pt-32 pb-24 px-6 sm:px-8 lg:px-12">
        <article class="bg-white dark:bg-gray-800 shadow-lg rounded-lg overflow-hidden">
            {{-- Page header --}}
            <header class="px-8 sm:px-10 lg:px-12 pt-10 pb-14 border-b border-gray-200 dark:border-gray-700">
                <h1 class="text-4xl font-bold text-gray-900 dark:text-white" data-preview-title>
                    {{ $page->title }}
                </h1>
            </header>

            {{-- Page content --}}
            <div class="px-8 sm:px-10 lg:px-12 py-10">
                <div class="prose prose-lg dark:prose-invert max-w-none" data-preview-content>
                    {!! $initialRenderedContent !!}
                </div>
            </div>
        </article>
    </div>
</div>

@endsection

@push('styles')
<style @cspNonce>
/* CAPTCHAウィジェットを非表示 */
.captcha-container,
.g-recaptcha,
.grecaptcha-badge,
.cf-turnstile,
#recaptcha-container,
iframe[src*="recaptcha"],
iframe[src*="turnstile"] {
    display: none !important;
}
</style>
@endpush

@push('scripts')
{{-- Applies what the editor sends: the body, the title and the custom CSS --}}
<x-content-editor.preview-frame-listener />
@endpush
