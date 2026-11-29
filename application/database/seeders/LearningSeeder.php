<?php

namespace Database\Seeders;

use App\Models\LearningCategory;
use App\Models\LearningLesson;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\QuizSet;
use Illuminate\Database\Seeder;

class LearningSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['slug' => 'traffic-signs', 'name' => 'Traffic Signs', 'description' => 'Mandatory, cautionary (warning), and informatory road signs for Indian roads.', 'sort_order' => 1],
            ['slug' => 'traffic-signals', 'name' => 'Traffic Signals', 'description' => 'Signal light phases, pedestrian signals, and hand signals.', 'sort_order' => 2],
            ['slug' => 'road-markings', 'name' => 'Road Markings', 'description' => 'Broken, solid, double-solid lines, zebra crossings, and junction box markings.', 'sort_order' => 3],
            ['slug' => 'driving-instructions', 'name' => 'Driving Instructions', 'description' => 'Core vehicle control: clutch, gears, steering, turning, reversing, and hill starts.', 'sort_order' => 4],
            ['slug' => 'driving-dos-and-donts', 'name' => "Driving Do's & Don'ts", 'description' => 'Defensive driving habits, seat belts, speed awareness, and distraction prevention.', 'sort_order' => 5],
            ['slug' => 'vehicle-knowledge', 'name' => 'Vehicle Knowledge', 'description' => 'Dashboard warning lights, tyres, brakes, fluids, battery, and daily safety checks.', 'sort_order' => 6],
            ['slug' => 'practice-tests', 'name' => 'Practice Tests', 'description' => 'Randomized road-safety and traffic-sign knowledge quizzes.', 'sort_order' => 7],
        ];

        $catMap = [];
        foreach ($categories as $cat) {
            $catMap[$cat['slug']] = LearningCategory::updateOrCreate(['slug' => $cat['slug']], [...$cat, 'is_active' => true]);
        }

        $lessons = [
            [
                'cat' => 'traffic-signs',
                'slug' => 'mandatory-stop-and-give-way',
                'title' => 'Mandatory Signs: STOP & Give Way',
                'sub_group' => 'Mandatory / Regulatory Signs',
                'summary' => 'Octagonal STOP sign and inverted triangle Give Way sign.',
                'content_body' => 'In India, the STOP sign is octagonal (8-sided) with a red background and white border, whereas Give Way is an inverted triangle with a red border. Both are mandatory regulatory signs.',
                'driving_response' => 'Come to a complete halt behind the stop line at a STOP sign; slow down and yield right-of-way at Give Way before merging.',
                'sort_order' => 1,
            ],
            [
                'cat' => 'traffic-signs',
                'slug' => 'warning-school-ahead-and-pedestrian',
                'title' => 'Cautionary Signs: School Ahead & Pedestrian Crossing',
                'sub_group' => 'Warning / Cautionary Signs',
                'summary' => 'Triangular warning signs alerting drivers to vulnerable road users.',
                'content_body' => 'Cautionary signs are equilateral triangles with a red border and white background. They warn of hazards ahead such as school zones, pedestrian crossings, sharp curves, or speed breakers.',
                'driving_response' => 'Reduce speed early, scan both sides of the road, and be ready to stop smoothly.',
                'sort_order' => 2,
            ],
            [
                'cat' => 'traffic-signals',
                'slug' => 'traffic-signal-phases-and-amber-rule',
                'title' => 'Red, Amber & Green Signal Phases',
                'sub_group' => 'Intersection Signals',
                'summary' => 'Understanding signal transitions and safe stopping distances.',
                'content_body' => 'Red means stop behind the stop line. Amber warns that the signal is about to turn red—do not accelerate to beat the light. Green permits proceeding only if the intersection ahead is clear.',
                'driving_response' => 'Check mirrors before braking on amber; never block a pedestrian zebra crossing.',
                'sort_order' => 1,
            ],
            [
                'cat' => 'road-markings',
                'slug' => 'solid-vs-broken-centre-lines',
                'title' => 'Broken vs Solid Centre Lines',
                'sub_group' => 'Road Lines',
                'summary' => 'When overtaking or lane changes are permitted vs prohibited.',
                'content_body' => 'A broken white centre line permits overtaking and lane changes when safe. A continuous solid white or yellow line indicates overtaking or crossing the line is prohibited due to limited visibility or narrow lanes.',
                'driving_response' => 'Stay within your lane on solid lines, especially on curves, bridges, and hillcrests.',
                'sort_order' => 1,
            ],
            [
                'cat' => 'driving-instructions',
                'slug' => 'clutch-biting-point-and-hill-start',
                'title' => 'Clutch Control & Hill Start Fundamentals',
                'sub_group' => 'Manual Control',
                'summary' => 'Using the handbrake and clutch biting point on inclines.',
                'content_body' => 'On an uphill slope, hold the vehicle with the handbrake, depress the clutch, select 1st gear, and gently bring the clutch to the biting point while applying light accelerator before releasing the handbrake.',
                'driving_response' => 'Avoid riding the clutch in traffic; use neutral and handbrake at long stops.',
                'sort_order' => 1,
            ],
            [
                'cat' => 'driving-dos-and-donts',
                'slug' => 'seatbelts-mirrors-and-blind-spots',
                'title' => 'Seat Belts, Mirrors & Blind-Spot Checks',
                'sub_group' => 'Safe Habits',
                'summary' => 'Pre-drive cockpit drill and mirror-signal-manoeuvre routine.',
                'content_body' => 'Always fasten seat belts before moving, adjust the seat and all three mirrors (IRVM and both ORVMs), and perform a quick shoulder check before changing lanes or pulling away.',
                'driving_response' => 'Follow Mirror → Signal → Manoeuvre for every turn or lane change.',
                'sort_order' => 1,
            ],
            [
                'cat' => 'vehicle-knowledge',
                'slug' => 'dashboard-warning-indicators',
                'title' => 'Essential Dashboard Warning Indicators',
                'sub_group' => 'Dashboard & Safety',
                'summary' => 'Distinguishing red stop-immediately warnings from amber advisories.',
                'content_body' => 'Red indicators (engine oil pressure, brake system/handbrake, battery charging, high coolant temperature) require immediate safe stopping. Amber indicators (check engine, ABS, low fuel) signal inspection is needed soon.',
                'driving_response' => 'If a red oil or temperature light illuminates while driving, pull over safely and switch off the engine.',
                'sort_order' => 1,
            ],
        ];

        foreach ($lessons as $l) {
            LearningLesson::updateOrCreate(
                ['slug' => $l['slug']],
                [
                    'learning_category_id' => $catMap[$l['cat']]->id,
                    'title' => $l['title'],
                    'sub_group' => $l['sub_group'],
                    'summary' => $l['summary'],
                    'content_body' => $l['content_body'],
                    'driving_response' => $l['driving_response'],
                    'sort_order' => $l['sort_order'],
                    'is_published' => true,
                    'version' => 1,
                ]
            );
        }

        $quiz = QuizSet::firstOrCreate(
            ['title' => 'Indian Road Safety & Traffic Signs Practice Test'],
            [
                'learning_category_id' => $catMap['practice-tests']->id,
                'description' => 'Randomized practice quiz covering mandatory signs, signals, road markings, and safe driving.',
                'question_count' => 5,
                'passing_score_percent' => 60,
                'max_attempts' => 5,
                'reattempt_cooldown_minutes' => 0,
                'randomize_questions' => true,
                'randomize_options' => true,
                'is_published' => true,
            ]
        );

        if ($quiz->questions()->count() === 0) {
            $questions = [
                [
                    'q' => 'What shape is a mandatory STOP sign on Indian roads?',
                    'exp' => 'The STOP sign is uniquely octagonal (8-sided) so drivers can recognize it even from behind or in poor visibility.',
                    'opts' => [
                        ['Octagonal (8-sided)', true],
                        ['Circular', false],
                        ['Inverted triangle', false],
                        ['Square', false],
                    ],
                ],
                [
                    'q' => 'What does a continuous solid white centre line indicate?',
                    'exp' => 'A continuous solid centre line prohibits overtaking or crossing into the opposing lane.',
                    'opts' => [
                        ['Do not cross or overtake across the line', true],
                        ['Overtake freely at any speed', false],
                        ['Parking is permitted on the centre line', false],
                        ['Only heavy vehicles may overtake', false],
                    ],
                ],
                [
                    'q' => 'When approaching a pedestrian zebra crossing with people waiting to cross, you should:',
                    'exp' => 'Slow down and stop behind the stop line to allow pedestrians to cross safely.',
                    'opts' => [
                        ['Slow down and stop to give way to pedestrians', true],
                        ['Honk continuously and accelerate', false],
                        ['Flash headlights and overtake', false],
                        ['Stop directly on top of the zebra stripes', false],
                    ],
                ],
                [
                    'q' => 'Which colour dashboard warning light generally requires pulling over safely as soon as possible?',
                    'exp' => 'Red warning lights (such as oil pressure or coolant overheating) indicate critical safety or mechanical issues.',
                    'opts' => [
                        ['Red warning indicator', true],
                        ['Blue high-beam indicator', false],
                        ['Green turn-signal indicator', false],
                        ['White clock display', false],
                    ],
                ],
                [
                    'q' => 'What is the correct sequence before changing lanes?',
                    'exp' => 'Always check mirrors (and blind spot), signal your intention early, and only then manoeuvre safely.',
                    'opts' => [
                        ['Mirror, Signal, Blind-spot check, then Manoeuvre', true],
                        ['Manoeuvre first, then signal', false],
                        ['Signal only after entering the next lane', false],
                        ['Honk without checking mirrors', false],
                    ],
                ],
            ];

            foreach ($questions as $item) {
                $question = QuizQuestion::create([
                    'quiz_set_id' => $quiz->id,
                    'question_text' => $item['q'],
                    'difficulty' => 'easy',
                    'explanation' => $item['exp'],
                    'is_active' => true,
                ]);
                foreach ($item['opts'] as $idx => [$text, $correct]) {
                    QuizOption::create([
                        'quiz_question_id' => $question->id,
                        'option_text' => $text,
                        'is_correct' => $correct,
                        'sort_order' => $idx + 1,
                    ]);
                }
            }
        }
    }
}
