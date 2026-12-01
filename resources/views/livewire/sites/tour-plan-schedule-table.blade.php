<x-data-table :title="'Weekly schedule for '.$planName">
    <x-table.head>
        <tr>
            <x-table.th scope="col">Start and end time</x-table.th>
            @foreach ($days as $name)
                <x-table.th scope="col" align="center">{{ $name }}</x-table.th>
            @endforeach
            <x-table.th scope="col">Guard name</x-table.th>
        </tr>
    </x-table.head>
    <tbody>
        @forelse ($rows as $row)
            <tr class="table-row-hover">
                <x-table.td class="whitespace-nowrap tabular-nums">{{ $row['time'] }}</x-table.td>
                @foreach ($row['days'] as $day => $status)
                    <x-table.td align="center" :muted="$status !== 'Scheduled'">
                        <span aria-hidden="true" title="{{ $status }}">{{ $status === 'Scheduled' ? '✓' : '×' }}</span>
                        <span class="sr-only">{{ $days[$day] }}: {{ $status }}</span>
                    </x-table.td>
                @endforeach
                <x-table.td class="whitespace-nowrap">{{ $row['guard'] }}</x-table.td>
            </tr>
        @empty
            <x-table.empty colspan="9">No patrol schedules yet.</x-table.empty>
        @endforelse
    </tbody>
</x-data-table>
