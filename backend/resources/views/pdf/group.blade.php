@extends('pdf.layout', ['subtitle' => ($group->direction?->name ?? '').' · '.($group->academicYear?->name ?? '')])

@section('content')
    @include('pdf.partials.stats')
    <h2>Talabalar ({{ $students->count() }})</h2>
    @if ($students->isEmpty())
        <div class="empty">Guruhda faol talabalar yo‘q.</div>
    @else
        <table class="data">
            <thead><tr><th>#</th><th>Talaba</th><th>Raqam</th><th class="num">Testlar</th><th class="num">O‘rtacha</th><th class="num">Eng yaxshi</th><th></th></tr></thead>
            <tbody>
            @foreach ($students as $index => $row)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['student_number'] }}</td>
                    <td class="num">{{ $row['tests'] }}</td>
                    <td class="num">{{ number_format($row['average'], 1) }}%</td>
                    <td class="num">{{ number_format($row['best'], 1) }}%</td>
                    <td><div class="bar"><span style="width: {{ min(100, max(0, $row['average'])) * 1.2 }}px"></span></div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    @if ($ranking->isNotEmpty())
        <h2>Guruh reytingi (TOP 10)</h2>
        <table class="data">
            <thead><tr><th>O‘rin</th><th>Talaba</th><th class="num">Testlar</th><th class="num">O‘rtacha</th></tr></thead>
            <tbody>
            @foreach ($ranking as $row)
                <tr><td>{{ $row['rank'] }}</td><td>{{ $row['name'] }}</td><td class="num">{{ $row['tests_taken'] }}</td><td class="num">{{ number_format($row['average_percentage'], 1) }}%</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endsection
