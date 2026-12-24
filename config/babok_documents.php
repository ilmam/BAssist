<?php

/**
 * Pre-approval baseline packages (BABOK-aligned).
 *
 * Package 1 Strategy ("Why") · Package 2 Requirements ("What") · Package 3 Traceability & Governance ("Proof").
 * The full project export pack remains the comprehensive dump of all artifacts.
 */
return [
    'documents' => [
        'strategy-analysis' => [
            'title' => 'ui.babok_package_strategy',
            'menu_title' => 'ui.babok_package_strategy_menu',
            'babok' => 'Chapter 6 — Strategy Analysis',
            'purpose' => 'ui.babok_package_strategy_help',
            'sections' => [
                [
                    'key' => 'current-state-and-needs',
                    'heading' => 'ui.babok_step_current_state_needs',
                    'babok' => 'Task 6.1 Analyze Current State',
                    'partial' => 'current-state-and-needs',
                    'filter_orphans' => false,
                ],
                [
                    'key' => 'future-state-and-objectives',
                    'heading' => 'ui.babok_step_future_state_objectives',
                    'babok' => 'Task 6.2 Define Future State',
                    'partial' => 'future-state-and-objectives',
                    'filter_orphans' => true,
                ],
                [
                    'key' => 'risk-assessment',
                    'heading' => 'ui.babok_step_risk_assessment',
                    'babok' => 'Task 6.3 Assess Risks',
                    'partial' => 'risk-assessment',
                    'filter_orphans' => false,
                ],
                [
                    'key' => 'change-strategy-scope',
                    'heading' => 'ui.babok_step_change_strategy_scope',
                    'babok' => 'Task 6.4 Define Change Strategy',
                    'partial' => 'change-strategy-scope',
                    'filter_orphans' => false,
                ],
            ],
        ],
        'requirements-design' => [
            'title' => 'ui.babok_package_requirements',
            'menu_title' => 'ui.babok_package_requirements_menu',
            'babok' => 'Chapter 7 — Requirements Analysis & Design Definition',
            'purpose' => 'ui.babok_package_requirements_help',
            'sections' => [
                [
                    'key' => 'stakeholder-requirements',
                    'heading' => 'ui.babok_doc_stakeholder_requirements',
                    'babok' => 'Task 7.1 Specify and Model Requirements',
                    'partial' => 'stakeholder-requirements',
                    'filter_orphans' => true,
                ],
                [
                    'key' => 'solution-requirements',
                    'heading' => 'ui.babok_doc_solution_requirements',
                    'babok' => 'Task 7.1 Specify and Model Requirements',
                    'partial' => 'solution-requirements',
                    'filter_orphans' => true,
                ],
                [
                    'key' => 'process-state-models',
                    'heading' => 'ui.babok_doc_process_state_models',
                    'babok' => 'Task 7.4 Define Design Options · Techniques 10.35 & 10.44',
                    'partial' => 'process-state-models',
                    'filter_orphans' => false,
                ],
                [
                    'key' => 'acceptance-criteria',
                    'heading' => 'ui.babok_doc_acceptance_criteria',
                    'babok' => 'Task 7.2 Verify Requirements · Technique 10.6',
                    'partial' => 'acceptance-criteria',
                    'filter_orphans' => true,
                ],
            ],
        ],
        'traceability-governance' => [
            'title' => 'ui.babok_package_proof',
            'menu_title' => 'ui.babok_package_proof_menu',
            'babok' => 'Chapters 3 & 5 — Planning, Monitoring & Traceability',
            'purpose' => 'ui.babok_package_proof_help',
            'sections' => [
                [
                    'key' => 'stakeholder-engagement',
                    'heading' => 'ui.babok_doc_stakeholder_engagement',
                    'babok' => 'Task 3.2 Stakeholder Engagement Approach',
                    'partial' => 'stakeholder-engagement',
                    'filter_orphans' => false,
                ],
                [
                    'key' => 'governance',
                    'heading' => 'ui.babok_doc_governance',
                    'babok' => 'Tasks 3.3 & 3.4 Governance / Information Management',
                    'partial' => 'governance',
                    'filter_orphans' => false,
                ],
                [
                    'key' => 'traceability-matrix',
                    'heading' => 'ui.babok_doc_traceability_matrix',
                    'babok' => 'Task 5.1 Trace Requirements',
                    'partial' => 'traceability-matrix',
                    'filter_orphans' => false,
                ],
            ],
        ],

        'raci-matrix' => [
            'title' => 'ui.pack_raci',
            'menu_title' => 'ui.pack_raci',
            'babok' => 'Technique 10.43.3 — Responsibility (RACI) Matrix',
            'purpose' => 'ui.pack_raci_help',
            'landscape' => true,
            'sections' => [
                ['key' => 'raci-matrix', 'heading' => 'ui.raci_matrix', 'babok' => 'Technique 10.43.3', 'partial' => 'raci-matrix'],
            ],
        ],

        'sequence-diagrams' => [
            'title' => 'ui.pack_sequences',
            'menu_title' => 'ui.pack_sequences',
            'babok' => 'Technique 10.42 — Sequence Diagrams',
            'purpose' => 'ui.pack_sequences_help',
            'landscape' => true,
            'reader_package' => true,
            'detailed' => true,
            'sections' => [
                ['key' => 'sequence-diagrams', 'heading' => 'ui.sequence_diagrams', 'babok' => 'Technique 10.42', 'partial' => 'pack-sequences'],
            ],
        ],

        'journeys' => [
            'title' => 'ui.pack_journeys',
            'menu_title' => 'ui.pack_journeys',
            'babok' => 'Technique 10.36 — Prototyping · User Flows',
            'purpose' => 'ui.pack_journeys_help',
            'landscape' => true,
            'reader_package' => true,
            'detailed' => true,
            'sections' => [
                ['key' => 'journeys', 'heading' => 'ui.journeys', 'babok' => 'Technique 10.36', 'partial' => 'pack-journeys'],
            ],
        ],

        'design-pack' => [
            'title' => 'ui.pack_design_only',
            'menu_title' => 'ui.pack_design_only',
            'babok' => 'Technique 10.36 Prototyping · Technique 10.42 Sequence Diagrams',
            'purpose' => 'ui.pack_design_only_help',
            'landscape' => true,
            'reader_package' => true,
            'detailed' => true,
            'sections' => [
                ['key' => 'screens', 'heading' => 'ui.pack_screen_flows_and_screens', 'babok' => 'Technique 10.36 Prototyping', 'partial' => 'pack-screens'],
                ['key' => 'sequence-diagrams', 'heading' => 'ui.sequence_diagrams', 'babok' => 'Technique 10.42', 'partial' => 'pack-sequences'],
            ],
        ],

        /*
         | Reader packages: each is complete on its own for one kind of reader, so shared parts
         | (diagrams, requirements, rules, vocabulary) are printed in both.
         |   reader_package — live records only, empty sections dropped, every open comment listed
         |   detailed       — what a builder needs on top (acceptance, full scenarios, design)
         */
        'requirements-validation' => [
            'title' => 'ui.pack_validation',
            'menu_title' => 'ui.pack_validation',
            'babok' => 'Tasks 7.3 Validate Requirements & 5.5 Approve Requirements',
            'purpose' => 'ui.pack_validation_help',
            'reader_package' => true,
            'detailed' => false,
            'sections' => [
                ['key' => 'why-and-scope', 'heading' => 'ui.pack_why_and_scope', 'babok' => 'Chapter 6 Strategy Analysis', 'partial' => 'pack-why-and-scope'],
                ['key' => 'how-it-works', 'heading' => 'ui.pack_how_it_works', 'babok' => 'Techniques 10.35 & 10.44', 'partial' => 'pack-how-it-works'],
                ['key' => 'capabilities', 'heading' => 'ui.pack_capabilities', 'babok' => 'Task 7.1 Specify and Model Requirements', 'partial' => 'pack-capabilities'],
                ['key' => 'rules', 'heading' => 'ui.pack_rules', 'babok' => 'Techniques 10.9 & 10.17', 'partial' => 'pack-rules'],
                ['key' => 'screens', 'heading' => 'ui.pack_screens', 'babok' => 'Technique 10.36 Prototyping', 'partial' => 'pack-screens'],
                ['key' => 'vocabulary', 'heading' => 'ui.pack_vocabulary', 'babok' => 'Technique 10.23 Glossary', 'partial' => 'pack-vocabulary'],
                ['key' => 'to-confirm', 'heading' => 'ui.pack_to_confirm', 'babok' => 'Task 7.3 Validate Requirements', 'partial' => 'pack-to-confirm'],
            ],
        ],
        'solution-requirements-designs' => [
            'title' => 'ui.pack_design',
            'menu_title' => 'ui.pack_design',
            'babok' => 'Chapter 7 — Requirements Analysis & Design Definition',
            'purpose' => 'ui.pack_design_help',
            'reader_package' => true,
            'detailed' => true,
            'sections' => [
                ['key' => 'why-and-scope', 'heading' => 'ui.pack_why_and_scope', 'babok' => 'Chapter 6 Strategy Analysis', 'partial' => 'pack-why-and-scope'],
                ['key' => 'how-it-works', 'heading' => 'ui.pack_how_it_works', 'babok' => 'Techniques 10.35 & 10.44', 'partial' => 'pack-how-it-works'],
                ['key' => 'capabilities', 'heading' => 'ui.pack_capabilities', 'babok' => 'Task 7.1 Specify and Model Requirements', 'partial' => 'pack-capabilities'],
                ['key' => 'rules', 'heading' => 'ui.pack_rules', 'babok' => 'Techniques 10.9 & 10.17', 'partial' => 'pack-rules'],
                ['key' => 'screens', 'heading' => 'ui.pack_screens', 'babok' => 'Technique 10.36 Prototyping', 'partial' => 'pack-screens'],
                ['key' => 'system-design', 'heading' => 'ui.pack_system_design', 'babok' => 'Techniques 10.12, 10.15 & 10.42', 'partial' => 'pack-system-design'],
                ['key' => 'vocabulary', 'heading' => 'ui.pack_vocabulary', 'babok' => 'Technique 10.23 Glossary', 'partial' => 'pack-vocabulary'],
            ],
        ],
    ],
];
