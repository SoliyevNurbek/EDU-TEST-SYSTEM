<table class="stats">
    <tr>
        <td><div class="label">Natijalar</div><div class="value">{{ $summary['count'] }}</div></td>
        <td><div class="label">O‘rtacha</div><div class="value">{{ number_format($summary['average'], 1) }}%</div></td>
        <td><div class="label">Eng yuqori</div><div class="value">{{ number_format($summary['best'], 1) }}%</div></td>
        <td><div class="label">{{ $summary['passed'] !== null ? 'O‘tganlar' : 'Eng past' }}</div><div class="value">{{ $summary['passed'] ?? number_format($summary['worst'], 1).'%' }}</div></td>
    </tr>
</table>
