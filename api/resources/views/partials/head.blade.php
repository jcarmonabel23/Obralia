<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ isset($title) && $title ? $title.' · ' : '' }}Obralia</title>
<link rel="icon" href="data:,">
<script nonce="{{ Vite::cspNonce() }}">try{if(localStorage.getItem('obralia.theme')==='dark')document.documentElement.classList.add('dark')}catch(e){}</script>
@vite(['resources/css/app.css', 'resources/js/app.js'])
@livewireStyles
