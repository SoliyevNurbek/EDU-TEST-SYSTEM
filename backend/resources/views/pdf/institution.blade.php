@extends('pdf.layout', ['subtitle' => $tests.' ta test · '.$students_tested.' ta talaba test topshirgan'])

@section('content')
    @include('pdf.partials.stats')
    <h2>Fanlar bo‘yicha</h2>
    <table class="data">
        <thead><tr><th>Fan</th><th class="num">Natijalar</th><th class="num">O‘rtacha</th><th></th></tr></thead>
        <tbody>
        @forelse ($by_subject as $row)
            <tr>
                <td>{{ $row['name'] }}</td>
                <td class="num">{{ $row['results'] }}</td>
                <td class="num">{{ $row['results'] ? number_format($row['average'], 1).'%' : '—' }}</td>
                <td><div class="bar"><span style="width: {{ min(100, max(0, $row['average'])) * 1.2 }}px"></span></div></td>
            </tr>
        @empty
            <tr><td colspan="4" class="empty">Fanlar yo‘q.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>Reyting (TOP 20)</h2>
    @if ($ranking->isEmpty())
        <div class="empty">Reyting uchun natijalar yo‘q.</div>
    @else
        <table class="data">
            <thead><tr><th>O‘rin</th><th>Talaba</th><th>Guruh</th><th class="num">Testlar</th><th class="num">O‘rtacha</th></tr></thead>
            <tbody>
            @foreach ($ranking as $row)
                <tr><td>{{ $row['rank'] }}</td><td>{{ $row['name'] }}</td><td>{{ $row['group'] ?? '—' }}</td><td class="num">{{ $row['tests_taken'] }}</td><td class="num">{{ number_format($row['average_percentage'], 1) }}%</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endsection
