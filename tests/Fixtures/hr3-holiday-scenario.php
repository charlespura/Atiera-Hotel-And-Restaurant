<?php

/** The same mutation scenario runs on legacy mysqli and Laravel's database connection. */
return static function ($service, string $prefix, string $userId): array {
    $normalize = static function (array $row): array {
        unset($row['holiday_id'], $row['holiday_type_id'], $row['created_at'], $row['updated_at']);

        return $row;
    };
    $type = ['type_name' => $prefix, 'description' => 'Parity type', 'color_code' => '#123abc', 'is_paid' => 1, 'pay_rule' => 'regular'];
    $out = [$service->saveType(null, $type)];
    $savedType = array_values(array_filter($service->types(), static fn ($t) => $t['type_name'] === $prefix))[0];
    $out[] = $normalize($savedType);
    $type['pay_rule'] = 'special';
    $type['is_paid'] = 0;
    $out[] = $service->saveType($savedType, $type);
    $out[] = $normalize($service->findType($savedType['holiday_type_id']));
    $holiday = ['holiday_type_id' => $savedType['holiday_type_id'], 'holiday_name' => $prefix.' fixed', 'holiday_date' => '2092-12-25',
        'description' => 'Parity holiday', 'is_recurring_yearly' => 1, 'status' => 'Active'];
    $out[] = $service->saveHoliday(null, $holiday, $userId);
    $find = static fn (int $year) => array_values(array_filter($service->holidays($year, 0), static fn ($h) => str_starts_with($h['holiday_name'], $prefix)));
    $savedHoliday = $find(2092)[0];
    $out[] = $normalize($service->findHoliday($savedHoliday['holiday_id']));
    $holiday['description'] = 'Updated description';
    $out[] = $service->saveHoliday($savedHoliday, $holiday, $userId);
    $out[] = $normalize($service->findHoliday($savedHoliday['holiday_id']));
    foreach ([['leap', '2092-02-29', 1, 'Active'], ['inactive', '2092-10-01', 1, 'Inactive'], ['once', '2092-11-01', 0, 'Active']] as [$name, $date, $recurring, $status]) {
        $service->saveHoliday(null, array_merge($holiday, ['holiday_name' => $prefix.' '.$name, 'holiday_date' => $date, 'is_recurring_yearly' => $recurring, 'status' => $status]), $userId);
    }
    $out[] = $service->copyRecurring(2092, $userId);
    $out[] = array_map($normalize, $find(2093));
    $out[] = $service->copyRecurring(2092, $userId);
    try {
        $service->deleteType($savedType);
        $out[] = 'unexpected deletion';
    } catch (Throwable $exception) {
        $out[] = $exception->getMessage();
    }
    foreach ([2092, 2093] as $year) {
        foreach ($find($year) as $row) {
            $service->deleteHoliday($row);
        }
    }
    $service->deleteType($savedType);
    $out[] = $service->findType($savedType['holiday_type_id']);

    return $out;
};
