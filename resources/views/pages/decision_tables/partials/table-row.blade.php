<tr>
    <td class="text-muted-foreground" data-number>{{ is_numeric($r) ? $r + 1 : '' }}</td>
    @foreach ($row['when'] as $i => $value)
        <td data-kind="when"><input type="text" class="kt-input" name="rows[{{ $r }}][when][{{ $i }}]" value="{{ $value }}"></td>
    @endforeach
    @foreach ($row['then'] as $j => $value)
        <td data-kind="then" class="bg-muted/40"><input type="text" class="kt-input" name="rows[{{ $r }}][then][{{ $j }}]" value="{{ $value }}"></td>
    @endforeach
    <td><input type="text" class="kt-input" name="rows[{{ $r }}][note]" value="{{ $row['note'] }}" data-note></td>
    <td><button type="button" class="kt-btn kt-btn-xs kt-btn-outline" data-remove-row title="Remove row">×</button></td>
</tr>
