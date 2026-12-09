<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class FeatureCodeController extends Controller
{
    private const CODES = [
        ['code' => '*2',   'key' => 'pickup'],
        ['code' => '*3',   'key' => 'dnd'],
        ['code' => '*4',   'key' => 'forward_all'],
        ['code' => '*5',   'key' => 'forward_busy'],
        ['code' => '*6',   'key' => 'forward_no_answer'],
        ['code' => '*52',  'key' => 'voicemail'],
        ['code' => '*67',  'key' => 'privacy'],
        ['code' => '*68',  'key' => 'park'],
        ['code' => '*88',  'key' => 'retrieve'],
        ['code' => '*98',  'key' => 'directory'],
        ['code' => '**',   'key' => 'transfer'],
        ['code' => '*9',   'key' => 'record'],
    ];

    public function index(): Response
    {
        return Inertia::render('PBX/FeatureCodes/Index', [
            'codes' => self::CODES,
        ]);
    }
}
