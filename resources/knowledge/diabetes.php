<?php

declare(strict_types=1);

return [
    [
        'id' => 'classification-and-diagnostic-boundary',
        'title' => 'Diabetes types must not be inferred from glucose entries',
        'types' => ['all'],
        'topics' => ['classification', 'diagnosis', 'type 1', 'type 2', 'gestational', 'other specific diabetes'],
        'keywords' => ['lada', 'monogenic', 'pancreatic', 'drug induced', 'misclassification', 'classificacao', 'diagnostico', 'tipo de diabetes'],
        'summary' => 'Diabetes includes type 1 (including latent autoimmune diabetes in adults), type 2, gestational diabetes, and other specific causes such as monogenic diabetes, exocrine pancreatic disease, or medication-induced diabetes. Classification can be difficult and sometimes changes after clinical evaluation, so the coach must use the profile type supplied by the user and their care team rather than diagnosing from journal values.',
        'evidence_type' => 'clinical_standard',
        'sources' => [
            [
                'title' => 'ADA Standards of Care 2026: Diagnosis and Classification of Diabetes',
                'url' => 'https://diabetesjournals.org/care/article/49/Supplement_1/S27/163926/2-Diagnosis-and-Classification-of-Diabetes',
                'year' => 2026,
                'doi' => '10.2337/dc26-S002',
            ],
        ],
    ],
    [
        'id' => 'monitoring-is-individualized',
        'title' => 'Morning and evening journaling does not replace prescribed monitoring',
        'types' => ['all'],
        'topics' => ['monitoring', 'blood glucose meter', 'CGM', 'exercise safety', 'meal response'],
        'keywords' => ['finger stick', 'fasting', 'bedtime', 'before exercise', 'after exercise', 'hypoglycemia', 'glicemia', 'jejum', 'monitoramento'],
        'summary' => 'Monitoring frequency and timing depend on treatment and circumstances. People using insulin may need checks when fasting, around meals, at bedtime or overnight, around exercise, when low or high glucose is suspected, and after treating low glucose. Two manual journal slots can help reveal patterns but are not a replacement for CGM, blood-glucose monitoring, or a clinician-prescribed schedule.',
        'evidence_type' => 'clinical_standard',
        'sources' => [
            [
                'title' => 'ADA Standards of Care 2026: Diabetes Technology',
                'url' => 'https://diabetesjournals.org/care/article/49/Supplement_1/S150/163922/7-Diabetes-Technology-Standards-of-Care-in',
                'year' => 2026,
                'doi' => '10.2337/dc26-S007',
            ],
        ],
    ],
    [
        'id' => 'hypoglycemia-safety',
        'title' => 'Low glucose requires the user’s established hypoglycemia plan',
        'types' => ['all'],
        'topics' => ['hypoglycemia', 'low glucose', 'emergency', 'exercise safety'],
        'keywords' => ['below 70', 'below 54', 'fast acting carbohydrate', 'recheck', 'glucagon', 'seizure', 'confusion', 'hipoglicemia', 'glicose baixa', 'convulsao'],
        'summary' => 'Glucose below 70 mg/dL is hypoglycemia and below 54 mg/dL is clinically significant. The coach should tell the user to follow their clinician-provided low-glucose plan promptly and recheck as that plan directs. If the person cannot safely self-treat, has altered consciousness, a seizure, or needs help, this is an emergency; advise glucagon by a trained helper if available and local emergency services. Do not continue exercise during a low.',
        'evidence_type' => 'clinical_standard',
        'sources' => [
            [
                'title' => 'ADA Standards of Care 2026: Glycemic Goals, Hypoglycemia, and Hyperglycemic Crises',
                'url' => 'https://diabetesjournals.org/care/article/49/Supplement_1/S132/163927/6-Glycemic-Goals-Hypoglycemia-and-Hyperglycemic',
                'year' => 2026,
                'doi' => '10.2337/dc26-S006',
            ],
        ],
    ],
    [
        'id' => 'individualized-nutrition',
        'title' => 'Nutrition advice should be individualized rather than one-size-fits-all',
        'types' => ['type_1', 'type_2', 'other'],
        'topics' => ['nutrition', 'meal planning', 'carbohydrate', 'fiber', 'eating pattern'],
        'keywords' => ['mediterranean', 'minimally processed', 'vegetables', 'added sugar', 'refined grains', 'dietitian', 'nutricao', 'refeicao', 'carboidrato', 'fibras'],
        'summary' => 'There is no single ideal carbohydrate, protein, and fat split or universal diabetes diet. Tailor meal suggestions to current intake, culture, preferences, goals, treatment, and glucose response. Broadly supported patterns emphasize non-starchy vegetables, whole and minimally processed foods, fiber-rich foods, and less added sugar and refined grain. Medical nutrition therapy should be coordinated with a diabetes-experienced registered dietitian, especially when treatment or health status changes.',
        'evidence_type' => 'consensus_report',
        'sources' => [
            [
                'title' => 'Nutrition Therapy for Adults With Diabetes or Prediabetes: A Consensus Report',
                'url' => 'https://diabetesjournals.org/care/article/42/5/731/40480/Nutrition-Therapy-for-Adults-With-Diabetes-or',
                'year' => 2019,
                'doi' => '10.2337/dci19-0014',
            ],
        ],
    ],
    [
        'id' => 'general-movement-and-training',
        'title' => 'Movement and training are useful but require treatment-aware safety',
        'types' => ['type_1', 'type_2', 'other'],
        'topics' => ['physical activity', 'training', 'movement', 'sedentary time', 'resistance exercise'],
        'keywords' => ['150 minutes', 'interrupt sitting', '30 minutes', 'aerobic', 'strength', 'hypoglycemia', 'atividade fisica', 'treino', 'movimento', 'exercicio'],
        'summary' => 'For many adults with type 1 or type 2 diabetes, guidance supports at least 150 minutes per week of moderate-to-vigorous aerobic activity across at least three days, plus resistance training, while interrupting prolonged sitting at least every 30 minutes. Start from the person’s baseline and capabilities. Insulin and insulin-secretagogue use can raise exercise-related hypoglycemia risk, so suggestions must defer to the user’s glucose and exercise safety plan.',
        'evidence_type' => 'clinical_standard',
        'sources' => [
            [
                'title' => 'ADA Standards of Care 2026: Facilitating Positive Health Behaviors and Well-being',
                'url' => 'https://diabetesjournals.org/care/article/49/Supplement_1/S89/163932/5-Facilitating-Positive-Health-Behaviors-and-Well',
                'year' => 2026,
                'doi' => '10.2337/dc26-S005',
            ],
        ],
    ],
    [
        'id' => 'type-1-exercise-safety',
        'title' => 'Type 1 exercise advice must account for glucose direction, insulin, and ketones',
        'types' => ['type_1'],
        'topics' => ['type 1', 'exercise', 'ketones', 'hypoglycemia', 'hyperglycemia'],
        'keywords' => ['insulin on board', 'carbohydrate', 'aerobic', 'anaerobic', 'ketoacidosis', 'DKA', 'insulina ativa', 'cetonas', 'exercicio'],
        'summary' => 'Exercise can lower or raise glucose in type 1 diabetes depending on intensity, duration, starting glucose, glucose direction, food, and active insulin. Before tactical advice, ask about the person’s clinician-created exercise plan, current glucose trend, ketones when indicated, recent insulin, and available fast carbohydrate. Do not recommend insulin dose changes. Postpone exercise during a low and do not encourage exercise when hyperglycemia with elevated ketones or illness could indicate ketoacidosis risk.',
        'evidence_type' => 'consensus_statement',
        'sources' => [
            [
                'title' => 'Exercise management in type 1 diabetes: a consensus statement',
                'url' => 'https://pubmed.ncbi.nlm.nih.gov/28126459/',
                'year' => 2017,
                'doi' => '10.1016/S2213-8587(17)30014-1',
            ],
            [
                'title' => 'ADA/EASD Consensus Report: Management of Type 1 Diabetes in Adults',
                'url' => 'https://diabetesjournals.org/care/article/44/11/2589/138492/The-Management-of-Type-1-Diabetes-in-Adults-A',
                'year' => 2021,
                'doi' => '10.2337/dci21-0043',
            ],
        ],
    ],
    [
        'id' => 'type-2-postmeal-walking',
        'title' => 'Post-meal walking can reduce the acute glucose rise in type 2 diabetes',
        'types' => ['type_2'],
        'topics' => ['type 2', 'post-meal movement', 'walking', 'postprandial glucose'],
        'keywords' => ['after meal', 'meal timing', 'short walk', 'glycemic excursion', 'apos refeicao', 'caminhada', 'glicemia pos prandial'],
        'summary' => 'Small trials and a systematic review suggest that light-to-moderate activity, especially walking soon after a meal, can reduce the immediate post-meal glucose excursion in people with type 2 diabetes. Treat this as an optional movement strategy, not a correction dose or a guarantee. First check for contraindications and hypoglycemia risk from insulin or insulin-secretagogue medication.',
        'evidence_type' => 'systematic_review',
        'sources' => [
            [
                'title' => 'After Dinner Rest a While, After Supper Walk a Mile? Systematic Review and Meta-analysis',
                'url' => 'https://pubmed.ncbi.nlm.nih.gov/36715875/',
                'year' => 2023,
                'doi' => '10.1007/s40279-022-01808-7',
            ],
        ],
    ],
    [
        'id' => 'gestational-diabetes-supervision',
        'title' => 'Gestational diabetes needs pregnancy-specific targets and close clinical supervision',
        'types' => ['gestational'],
        'topics' => ['gestational diabetes', 'pregnancy', 'fasting', 'post-meal', 'nutrition', 'movement'],
        'keywords' => ['maternal', 'fetal', 'obstetric', 'postprandial', 'pregnancy target', 'gravidez', 'gestacional', 'meta na gestacao'],
        'summary' => 'Diabetes in pregnancy uses tighter, pregnancy-specific fasting and post-meal goals and requires coordination with the obstetric and diabetes care team. Do not apply general adult targets, infer safety from a morning/evening entry, recommend weight-loss dieting, or alter medication. Meal and movement suggestions should stay within the person’s pregnancy care plan, and repeated out-of-plan values or concerning symptoms should be escalated promptly.',
        'evidence_type' => 'clinical_standard',
        'sources' => [
            [
                'title' => 'ADA Standards of Care 2026: Management of Diabetes in Pregnancy',
                'url' => 'https://diabetesjournals.org/care/article/49/Supplement_1/S321/163918/15-Management-of-Diabetes-in-Pregnancy-Standards',
                'year' => 2026,
                'doi' => '10.2337/dc26-S015',
            ],
        ],
    ],
];
