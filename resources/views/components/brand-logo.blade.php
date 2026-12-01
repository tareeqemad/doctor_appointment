{{--
    The Vistora logo: the robot receptionist (mark) and the drawn wordmark. Both are inlined from
    resources/images/brand, so they follow the theme: the wordmark takes the text colour, the headset
    the --brand-gear colour. The collapsed sidebar shows only the mark. Static copies: public/brand.
--}}
<span {{ $attributes->class('brand') }} role="img" aria-label="{{ config('app.name') }}">
    {!! file_get_contents(resource_path('images/brand/mark.svg')) !!}
    {!! file_get_contents(resource_path('images/brand/wordmark.svg')) !!}
</span>
