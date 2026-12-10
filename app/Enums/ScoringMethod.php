<?php

namespace App\Enums;

/**
 * How a component turns accepted records into a mark. Mirrors the branches of
 * calc() in the Python prototype (app.py), which is the reference implementation.
 */
enum ScoringMethod: string
{
    case Teach = 'teach';           // I-A: accepted hours vs individual target -> rubric score
    case Quality = 'quality';       // I-B: student evaluation 50% + pencerapan 50%
    case Average = 'avg';           // evaluator scores each record 1..5, averaged
    case Ubp = 'ubp';               // II-A: supervision units by level and role vs grade target
    case Research = 'research';     // III-A: Ketua / Ahli / Proposal involvement
    case Output = 'output';         // III-B: number of outputs vs grade target
    case PubQuality = 'pubquality'; // III-C: indexed-publication units vs grade target
    case Cpd = 'cpd';               // IV-A: training hours vs 40
    case Grant = 'grant';           // J2-A1: grant units (Ketua 2, Ahli 1) vs grade target
    case Impact = 'impact';         // J2-A2: one overall 1..5 score by path A/B
    case PubCount = 'pubcount';     // J2-B1: publication count vs grade target
    case PubIndex = 'pubindex';     // J2-B2: MyCite + Scopus/WoS/ERA counts vs grade targets
    case Bonus = 'bonus';           // B-*: evaluator proposal, admin approves

    /** Methods where the evaluator must give each accepted record a 1..5 score. */
    public function needsRecordScore(): bool
    {
        return $this === self::Average;
    }
}
