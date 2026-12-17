@php $cls = ['in_stock' => 'text-deep', 'on_order' => 'text-[#8A5A00]', 'unavailable' => 'text-danger'][$a['status']] ?? 'text-steel'; @endphp
<span class="inline-flex items-center gap-1 text-[13px] font-semibold {{ $cls }}"><span class="size-2 rounded-full bg-current"></span>{{ $a['label'] }}</span>
