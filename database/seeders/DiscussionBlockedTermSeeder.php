<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\DiscussionBlockedTerm;
use Illuminate\Database\Seeder;

class DiscussionBlockedTermSeeder extends Seeder
{
    /**
     * Basic English and Polish swears. “wtf” is intentionally omitted.
     *
     * @var list<string>
     */
    private const TERMS = [
        'asshole',
        'bastard',
        'bitch',
        'bullshit',
        'chuj',
        'chuja',
        'chuje',
        'chuju',
        'cipa',
        'cipy',
        'cunt',
        'dick',
        'fuck',
        'fucked',
        'fucker',
        'fucking',
        'jebać',
        'jebana',
        'jebany',
        'jebie',
        'kutas',
        'kurwa',
        'kurwo',
        'kurwy',
        'kurwą',
        'kurwę',
        'motherfucker',
        'pierdol',
        'pierdoli',
        'pierdolić',
        'pierdolę',
        'piss',
        'pizda',
        'pizdy',
        'pojeb',
        'shit',
        'shitting',
        'skurwysyn',
        'slut',
        'spierdalaj',
        'twat',
        'wanker',
        'whore',
    ];

    public function run(): void
    {
        foreach (self::TERMS as $word) {
            DiscussionBlockedTerm::query()->firstOrCreate(['word' => $word]);
        }
    }
}
