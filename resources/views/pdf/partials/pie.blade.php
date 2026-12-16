<table width="100%" style="border-top: 0.3mm solid #cbd5e1; font-size: 7pt; color: #64748b;">
    <tr>
        <td width="60%" style="padding-top: 1.5mm;">
            {{ $empresa?->razon_social }}@if ($empresa?->ruc) · RUC {{ $empresa->ruc }}@endif
        </td>
        <td width="40%" style="padding-top: 1.5mm; text-align: right;">
            Impreso {{ now()->format('d/m/Y H:i') }} · Página {PAGENO} de {nbpg}
        </td>
    </tr>
</table>
