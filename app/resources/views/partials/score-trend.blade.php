@php
    $rows = collect($trend)->values();
    $width = 760; $height = 260; $left = 48; $right = 22; $top = 20; $bottom = 48;
    $plotWidth = $width - $left - $right; $plotHeight = $height - $top - $bottom;
    $step = $rows->count() > 1 ? $plotWidth / ($rows->count() - 1) : 0;
    $point = fn ($score, $index) => ($left + ($index * $step)).','.($top + ((100 - $score) / 50 * $plotHeight));
    $studentPoints = $rows->map(fn ($row, $index) => $point($row['score'], $index))->implode(' ');
    $classPoints = $rows->map(fn ($row, $index) => $point($row['class_average'], $index))->implode(' ');
@endphp
<section class="card panel trend-card">
    <div class="section-head"><div><h2>{{ $title }}</h2><p>{{ $subtitle }}</p></div><div class="chart-legend"><span class="legend-dot blue"></span>{{ $primaryLabel ?? 'Nilai siswa' }} <span class="legend-dot gray"></span>Rata-rata kelas</div></div>
    @if($rows->isEmpty())
        <div class="empty">Belum ada rangkaian nilai untuk ditampilkan.</div>
    @else
        <div class="trend-chart-wrap"><svg class="trend-chart" viewBox="0 0 {{ $width }} {{ $height }}" role="img" aria-label="Grafik perkembangan nilai">
            @foreach([60,70,80,90] as $tick)
                @php($y=$top+((100-$tick)/50*$plotHeight))
                <line x1="{{ $left }}" y1="{{ $y }}" x2="{{ $width-$right }}" y2="{{ $y }}" class="grid-line" />
                <text x="8" y="{{ $y+5 }}" class="axis-label">{{ $tick }}</text>
            @endforeach
            <polyline points="{{ $classPoints }}" class="trend-line class-line" />
            <polyline points="{{ $studentPoints }}" class="trend-line student-line" />
            @foreach($rows as $index=>$row)
                @php($x=$left+($index*$step)) @php($studentY=$top+((100-$row['score'])/50*$plotHeight))
                <circle cx="{{ $x }}" cy="{{ $studentY }}" r="5" class="trend-point" />
                <text x="{{ $x }}" y="{{ $studentY-10 }}" text-anchor="middle" class="point-label">{{ number_format($row['score'],0) }}</text>
                <text x="{{ $x }}" y="{{ $height-12 }}" text-anchor="middle" class="axis-label x-label">{{ $row['label'] }}</text>
            @endforeach
        </svg></div>
    @endif
</section>
