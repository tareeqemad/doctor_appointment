{{--
    One slim line of key numbers under the filters.
    <x-index.figures :items="[['label' => 'Total', 'value' => 60], ['label' => 'Active', 'value' => 48, 'tone' => 'success']]" />
    tone (optional): primary | success | warning | danger
--}}
@props(['items'])

<dl {{ $attributes->class(['index-figures']) }}>
    @foreach ($items as $item)
        @php($tone = $item['tone'] ?? null)
        <div @class(['index-figure', "tone-{$tone}" => $tone])>
            <dt>{{ $item['label'] }}</dt>
            <dd>{{ is_numeric($item['value']) ? number_format($item['value']) : $item['value'] }}</dd>
        </div>
    @endforeach
</dl>
