<?php

namespace App\Modules\Reporting\Sections;

/** Section types a report template may list, in their default order. */
final class SectionRegistry
{
    public const SECTIONS = [
        'cover' => CoverSection::class,
        'executive_summary' => ExecutiveSummarySection::class,
        'project_overview' => ProjectOverviewSection::class,
        'scope_methodology' => ScopeMethodologySection::class,
        'study_team' => StudyTeamSection::class,
        'data_collection' => DataCollectionSection::class,
        'sample_summary' => SampleSummarySection::class,
        'time_statistics' => TimeStatisticsSection::class,
        'standard_time' => StandardTimeSection::class,
        'motion_analysis' => MotionAnalysisSection::class,
        'value_analysis' => ValueAnalysisSection::class,
        'delay_analysis' => DelayAnalysisSection::class,
        'bottlenecks' => BottleneckSection::class,
        'process_flow' => ProcessFlowSection::class,
        'changeover_analysis' => ChangeoverSection::class,
        'line_balance' => LineBalanceSection::class,
        'oee_analysis' => OeeSection::class,
        'work_sampling' => WorkSamplingSection::class,
        'kpis' => KpiSection::class,
        'findings' => FindingsSection::class,
        'recommendations' => RecommendationsSection::class,
        'action_plan' => ActionPlanSection::class,
        'opportunities' => OpportunitiesSection::class,
        'benefits' => BenefitsSection::class,
        'conclusion' => ConclusionSection::class,
        'appendix' => AppendixSection::class,
        'observation_log' => ObservationLogSection::class,
    ];

    /** Sections that need a single study (skipped in project reports). */
    public const STUDY_ONLY = ['scope_methodology', 'study_team', 'data_collection', 'bottlenecks', 'process_flow', 'changeover_analysis', 'line_balance', 'oee_analysis', 'sample_summary', 'time_statistics', 'standard_time', 'motion_analysis', 'value_analysis', 'delay_analysis', 'work_sampling', 'observation_log'];

    public static function make(string $type): Section
    {
        $class = self::SECTIONS[$type] ?? throw new \InvalidArgumentException("Unknown report section {$type}");

        return new $class;
    }
}
