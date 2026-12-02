<?php

namespace Database\Seeders\Demo;

use App\Models\User;

/**
 * デモ利用者（UserSeeder で作成済みの10名）の呼び名と部門の構成。
 */
final class DemoUsers
{
    /** @var array<string, string> 呼び名 => メールアドレス */
    public const EMAILS = [
        'hq' => 'hq@example.com',
        'kobayashi' => 'applicant@example.com',
        'sato' => 'applicant-dev1-02@example.com',
        'inoue' => 'applicant-dev1-03@example.com',
        'suzuki' => 'applicant-dev1-04@example.com',
        'natsume' => 'dept@example.com',
        'jiro' => 'applicant2@example.com',
        'shinji' => 'dept2@example.com',
        'saburo' => 'applicant3@example.com',
        'yumi' => 'dept3@example.com',
    ];

    /** @var array<string, string> 部門名 => 部門管理者の呼び名 */
    public const MANAGERS = [
        '開発1部' => 'natsume',
        '開発2部' => 'shinji',
        '開発3部' => 'yumi',
    ];

    /** @var array<string, list<string>> 部門名 => メンバー（申請者ロール）の呼び名 */
    public const MEMBERS = [
        '開発1部' => ['kobayashi', 'sato', 'inoue', 'suzuki'],
        '開発2部' => ['jiro'],
        '開発3部' => ['saburo'],
    ];

    /**
     * @return array<string, User>
     */
    public static function load(): array
    {
        $users = [];
        foreach (self::EMAILS as $alias => $email) {
            $users[$alias] = User::query()->where('email', $email)->firstOrFail();
        }

        return $users;
    }

    /**
     * @param  array<string, User>  $users
     */
    public static function aliasOf(array $users, int $userId): ?string
    {
        foreach ($users as $alias => $user) {
            if ($user->id === $userId) {
                return $alias;
            }
        }

        return null;
    }
}
