@php
    $maxBar = $barColumn ? max(1, max(array_column($rows, $barColumn) ?: [0])) : 1;
@endphp

@if ($rows)
    <div class="dental-table-scroll" role="region" tabindex="0" aria-label="{{ $title }}">
        <table>
            <thead>
                <tr>
                    @foreach ($columns as $key => [$heading, $type])
                        <th scope="col" @class(['is-number' => $type !== 'text'])>{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        @foreach ($columns as $key => [$heading, $type])
                            @php
                                $value = $row[$key] ?? null;
                                $display = match (true) {
                                    $value === null || $value === '' => '—',
                                    $type === 'decimal' => number_format($value, 2),
                                    $type === 'number' => number_format($value),
                                    $type === 'percent' => number_format($value, 1).'%',
                                    default => $value,
                                };
                            @endphp
                            @if ($loop->first)
                                <th scope="row">{{ $display }}</th>
                            @else
                                <td @class(['is-number' => $type !== 'text'])>
                                    {{ $display }}
                                    @if ($key === $barColumn)
                                        <span class="dental-table-bar" aria-hidden="true"><span style="--fill: {{ 100 * $value / $maxBar }}%"></span></span>
                                    @endif
                                </td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@else
    <p class="dental-empty" role="status">ไม่มีข้อมูลในช่วงที่เลือก</p>
@endif
