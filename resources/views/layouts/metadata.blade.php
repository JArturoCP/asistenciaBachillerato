@php
    $title = 'SIGO: Sistema Integral de Gestión y Orientación Escolar de la Zona Escolar BG 022';
    $description = $title.'. Desarrollado e impulsado por Heriberto González Cayetano y Jordan Ramírez Hernández';
@endphp

<title>{{ $title }}</title>
<meta name="description" content="{{ $description }}">
<meta property="og:site_name" content="SIGO">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
@include('layouts.favicon')
