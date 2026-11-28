<?php
defined('ABSPATH') || exit;

/** Giờ trực theo múi giờ Mỹ (mặc định America/Chicago). */
final class KSKChat_Hours {

    public static function is_online(?int $ts = null): bool {
        $s = KSKChat_Settings::all();
        if (!empty($s['force_offline'])) {
            return false;
        }
        try {
            $tz = new DateTimeZone($s['timezone'] ?: 'America/Chicago');
        } catch (Throwable $e) {
            $tz = new DateTimeZone('America/Chicago');
        }
        $now = (new DateTimeImmutable('@' . ($ts ?? time())))->setTimezone($tz);
        $day = (int) $now->format('w');
        $slot = $s['hours'][$day] ?? null;
        if (!$slot || empty($slot[0]) || empty($slot[1])) {
            return false;
        }
        $hm = $now->format('H:i');
        return $hm >= $slot[0] && $hm < $slot[1];
    }

    /** Hiển thị đúng các khoảng giờ đã lưu, kể cả khi từng ngày khác nhau. */
    public static function label(): string {
        $s = KSKChat_Settings::all();
        $h = $s['hours'];
        $tzn = [
            'America/Chicago' => 'US Central', 'America/New_York' => 'US Eastern',
            'America/Denver' => 'US Mountain', 'America/Los_Angeles' => 'US Pacific',
            'Asia/Ho_Chi_Minh' => 'GMT+7 · Ho Chi Minh City',
        ][$s['timezone']] ?? $s['timezone'];
        $names = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $groups = [];
        foreach ($names as $i => $name) {
            $slot = $h[($i + 1) % 7] ?? null;
            if (empty($slot[0]) || empty($slot[1]) || $slot[0] >= $slot[1]) {
                continue;
            }
            $range = implode('–', $slot);
            $last = count($groups) - 1;
            if ($last >= 0 && $groups[$last][1] === $i - 1 && $groups[$last][2] === $range) {
                $groups[$last][1] = $i;
            } else {
                $groups[] = [$i, $i, $range];
            }
        }
        if (!$groups) {
            return '';
        }
        $labels = array_map(static fn($g) => $names[$g[0]] . ($g[0] === $g[1] ? '' : '–' . $names[$g[1]]) . ' ' . $g[2], $groups);
        return implode(', ', $labels) . " ($tzn)";
    }
}
