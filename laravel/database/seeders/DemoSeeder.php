<?php

namespace Database\Seeders;

use App\Models\CalendarEvent;
use App\Models\CalendarEventAttendee;
use App\Models\Clergy;
use App\Models\ClergyAssignment;
use App\Models\Contact;
use App\Models\ContactCertification;
use App\Models\CustomField;
use App\Models\EntityType;
use App\Models\Form;
use App\Models\FormationEnrollment;
use App\Models\FormationProgram;
use App\Models\FormationSession;
use App\Models\FormSubmission;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DemoSeeder extends Seeder
{
    private const JURISDICTION_ID = '10000000-0000-4000-8000-000000000001';

    private const CLERGY_TYPE_ID = '11000000-0000-4000-8000-000000000000';

    private const PARISH_TYPE_ID = '11000000-0000-4000-8000-000000000001';

    private const OFFICE_TYPE_ID = '11000000-0000-4000-8000-000000000002';

    private const SCHOOL_TYPE_ID = '11000000-0000-4000-8000-000000000003';

    private const CATHEDRAL_ID = '20000000-0000-4000-8000-000000000001';

    private const ST_FRANCIS_ID = '20000000-0000-4000-8000-000000000002';

    private const HOLY_FAMILY_ID = '20000000-0000-4000-8000-000000000003';

    private const ACADEMY_ID = '20000000-0000-4000-8000-000000000004';

    private const DIOCESAN_OFFICE_ID = '20000000-0000-4000-8000-000000000005';

    private const CONTACT_FR_OCONNOR_ID = '30000000-0000-4000-8000-000000000001';

    private const CONTACT_FR_MENDOZA_ID = '30000000-0000-4000-8000-000000000002';

    private const CONTACT_DCN_CHEN_ID = '30000000-0000-4000-8000-000000000003';

    private const CONTACT_CHANCELLOR_ID = '30000000-0000-4000-8000-000000000004';

    private const CONTACT_PRINCIPAL_ID = '30000000-0000-4000-8000-000000000005';

    private const CONTACT_YOUTH_ID = '30000000-0000-4000-8000-000000000006';

    private const CLERGY_OCONNOR_ID = '40000000-0000-4000-8000-000000000001';

    private const CLERGY_MENDOZA_ID = '40000000-0000-4000-8000-000000000002';

    private const CLERGY_CHEN_ID = '40000000-0000-4000-8000-000000000003';

    private const FORM_PARISH_ID = '50000000-0000-4000-8000-000000000001';

    private const FORM_MINISTRY_ID = '50000000-0000-4000-8000-000000000002';

    public function run(): void
    {
        $password = config('demo.user_password');

        if (! is_string($password) || $password === '') {
            throw new RuntimeException('DEMO_USER_PASSWORD is required when demo mode is enabled.');
        }

        $jurisdiction = $this->seedJurisdiction();
        $this->seedEntityTypes();
        $user = $this->seedUser($jurisdiction, $password);
        $this->seedCustomFields();
        $this->seedOrganizations();
        $this->seedContactsAndClergy();
        $this->seedForms();
        $this->seedGroups();
        $this->seedFormation($user);
        $this->seedCalendarEvents($user);
        $this->call(LiturgicalCalendarSeeder::class);
    }

    private function seedJurisdiction(): Jurisdiction
    {
        return Jurisdiction::query()->updateOrCreate(
            ['id' => self::JURISDICTION_ID],
            [
                'name' => 'Diocese of St. Jude',
                'type' => 'diocese',
                'province' => 'Province of St. Jude',
                'state' => 'EX',
                'city' => 'St. Jude',
                'bishop' => 'Most Rev. Thomas Alvarez',
                'website' => 'https://stjudediocese.example.invalid',
                'email' => 'office@stjudediocese.example.invalid',
                'phone' => '+1 202-555-0100',
                'address' => [
                    'street' => '100 Cathedral Square',
                    'city' => 'St. Jude',
                    'state' => 'EX',
                    'zip' => '00001',
                ],
                'is_external' => false,
                'locked' => false,
            ],
        );
    }

    private function seedEntityTypes(): void
    {
        $types = [
            [
                'id' => self::CLERGY_TYPE_ID,
                'name' => 'Clergy',
                'slug' => EntityType::SLUG_CLERGY,
                'base_entity' => EntityType::BASE_CONTACT,
                'icon' => 'church',
                'color' => 'purple',
                'description' => 'Ordained bishops, priests, and deacons serving the diocese.',
            ],
            [
                'id' => self::PARISH_TYPE_ID,
                'name' => 'Parish',
                'slug' => EntityType::SLUG_PARISH,
                'base_entity' => EntityType::BASE_ORGANIZATION,
                'icon' => 'building-2',
                'color' => 'emerald',
                'description' => 'Canonical parishes and cathedral communities.',
            ],
            [
                'id' => self::SCHOOL_TYPE_ID,
                'name' => 'School',
                'slug' => EntityType::SLUG_SCHOOL,
                'base_entity' => EntityType::BASE_ORGANIZATION,
                'icon' => 'graduation-cap',
                'color' => 'blue',
                'description' => 'Catholic elementary, middle, and high schools.',
            ],
            [
                'id' => self::OFFICE_TYPE_ID,
                'name' => 'Office',
                'slug' => EntityType::SLUG_OFFICE,
                'base_entity' => EntityType::BASE_ORGANIZATION,
                'icon' => 'briefcase',
                'color' => 'slate',
                'description' => 'Diocesan departments and pastoral offices.',
            ],
        ];

        foreach ($types as $type) {
            EntityType::withoutGlobalScopes()->updateOrCreate(
                ['id' => $type['id']],
                [
                    ...$type,
                    'jurisdiction_id' => self::JURISDICTION_ID,
                    'is_system' => true,
                    'is_active' => true,
                ],
            );
        }
    }

    private function seedUser(Jurisdiction $jurisdiction, string $password): User
    {
        $user = User::query()->updateOrCreate(
            ['email' => config('demo.user_email')],
            [
                'name' => 'Demo User',
                'password' => $password,
                'email_verified_at' => now(),
            ],
        );

        $team = $user->ownedTeams()->updateOrCreate(
            ['personal_team' => true],
            [
                'name' => 'Diocese of St. Jude',
                'jurisdiction_id' => $jurisdiction->id,
            ],
        );

        $user->forceFill(['current_team_id' => $team->id])->save();

        return $user;
    }

    private function seedCustomFields(): void
    {
        $fields = [
            [
                'key' => 'safe_environment_status',
                'entity_type' => 'contact',
                'label' => 'Safe Environment Status',
                'type' => 'select',
                'options' => ['Compliant', 'Renewal Due', 'Pending'],
                'required' => false,
                'order' => 1,
            ],
            [
                'key' => 'preferred_language',
                'entity_type' => 'contact',
                'label' => 'Preferred Ministry Language',
                'type' => 'select',
                'options' => ['English', 'Spanish', 'Mandarin', 'Vietnamese'],
                'required' => false,
                'order' => 2,
            ],
            [
                'key' => 'weekend_mass_attendance',
                'entity_type' => 'organization',
                'label' => 'Average Weekend Mass Attendance',
                'type' => 'number',
                'options' => null,
                'required' => false,
                'order' => 1,
            ],
        ];

        foreach ($fields as $field) {
            CustomField::withoutGlobalScopes()->updateOrCreate(
                [
                    'jurisdiction_id' => self::JURISDICTION_ID,
                    'entity_type' => $field['entity_type'],
                    'key' => $field['key'],
                ],
                [
                    ...$field,
                    'jurisdiction_id' => self::JURISDICTION_ID,
                ],
            );
        }
    }

    private function seedOrganizations(): void
    {
        $organizations = [
            [
                'id' => self::CATHEDRAL_ID,
                'entity_type_id' => self::PARISH_TYPE_ID,
                'name' => 'Cathedral of St. Jude',
                'address' => ['street' => '100 Cathedral Square', 'city' => 'St. Jude', 'state' => 'EX', 'zip' => '00001'],
                'phone' => '+1 202-555-0101',
                'email' => 'office@cathedral.stjude.example.invalid',
                'website' => 'https://cathedral.stjude.example.invalid',
                'custom_data' => ['weekend_mass_attendance' => 1450],
            ],
            [
                'id' => self::ST_FRANCIS_ID,
                'entity_type_id' => self::PARISH_TYPE_ID,
                'name' => 'St. Francis of Assisi Parish',
                'address' => ['street' => '240 Riverbend Road', 'city' => 'Mercy Falls', 'state' => 'EX', 'zip' => '00002'],
                'phone' => '+1 202-555-0102',
                'email' => 'parish@stfrancis.stjude.example.invalid',
                'website' => 'https://stfrancis.stjude.example.invalid',
                'custom_data' => ['weekend_mass_attendance' => 980],
            ],
            [
                'id' => self::HOLY_FAMILY_ID,
                'entity_type_id' => self::PARISH_TYPE_ID,
                'name' => 'Holy Family Parish',
                'address' => ['street' => '815 Meadow Lane', 'city' => 'Oakridge', 'state' => 'EX', 'zip' => '00003'],
                'phone' => '+1 202-555-0103',
                'email' => 'hello@holyfamily.stjude.example.invalid',
                'website' => 'https://holyfamily.stjude.example.invalid',
                'custom_data' => ['weekend_mass_attendance' => 720],
            ],
            [
                'id' => self::ACADEMY_ID,
                'entity_type_id' => self::SCHOOL_TYPE_ID,
                'name' => 'St. Jude Catholic Academy',
                'address' => ['street' => '120 Scholar Way', 'city' => 'St. Jude', 'state' => 'EX', 'zip' => '00001'],
                'phone' => '+1 202-555-0104',
                'email' => 'admissions@academy.stjude.example.invalid',
                'website' => 'https://academy.stjude.example.invalid',
                'custom_data' => null,
            ],
            [
                'id' => self::DIOCESAN_OFFICE_ID,
                'entity_type_id' => self::OFFICE_TYPE_ID,
                'name' => 'Diocesan Pastoral Center',
                'address' => ['street' => '102 Cathedral Square', 'city' => 'St. Jude', 'state' => 'EX', 'zip' => '00001'],
                'phone' => '+1 202-555-0105',
                'email' => 'pastoral@stjude.example.invalid',
                'website' => 'https://pastoral.stjude.example.invalid',
                'custom_data' => null,
            ],
        ];

        foreach ($organizations as $org) {
            Organization::withoutGlobalScopes()->updateOrCreate(
                ['id' => $org['id']],
                [
                    ...$org,
                    'jurisdiction_id' => self::JURISDICTION_ID,
                ],
            );
        }
    }

    private function seedContactsAndClergy(): void
    {
        $contacts = [
            [
                'id' => self::CONTACT_FR_OCONNOR_ID,
                'first_name' => 'Michael',
                'last_name' => "O'Connor",
                'title' => 'Rev.',
                'role' => 'Rector & Pastor',
                'entity_type_id' => self::CLERGY_TYPE_ID,
                'organization_id' => self::CATHEDRAL_ID,
                'email' => 'fr.oconnor@cathedral.stjude.example.invalid',
                'phone' => '+1 202-555-0111',
                'notes' => 'Rector of the Cathedral of St. Jude and Vicar Forane.',
                'custom_data' => ['safe_environment_status' => 'Compliant', 'preferred_language' => 'English'],
            ],
            [
                'id' => self::CONTACT_FR_MENDOZA_ID,
                'first_name' => 'Carlos',
                'last_name' => 'Mendoza',
                'title' => 'Rev.',
                'role' => 'Pastor',
                'entity_type_id' => self::CLERGY_TYPE_ID,
                'organization_id' => self::ST_FRANCIS_ID,
                'email' => 'fr.mendoza@stfrancis.stjude.example.invalid',
                'phone' => '+1 202-555-0112',
                'notes' => 'Bilingual pastor serving St. Francis of Assisi Parish.',
                'custom_data' => ['safe_environment_status' => 'Compliant', 'preferred_language' => 'Spanish'],
            ],
            [
                'id' => self::CONTACT_DCN_CHEN_ID,
                'first_name' => 'David',
                'last_name' => 'Chen',
                'title' => 'Dcn.',
                'role' => 'Permanent Deacon',
                'entity_type_id' => self::CLERGY_TYPE_ID,
                'organization_id' => self::HOLY_FAMILY_ID,
                'email' => 'dcn.chen@holyfamily.stjude.example.invalid',
                'phone' => '+1 202-555-0113',
                'notes' => 'Coordinates RCIA and hospital ministry at Holy Family.',
                'custom_data' => ['safe_environment_status' => 'Compliant', 'preferred_language' => 'Mandarin'],
            ],
            [
                'id' => self::CONTACT_CHANCELLOR_ID,
                'first_name' => 'Elena',
                'last_name' => 'Morales',
                'title' => 'Dr.',
                'role' => 'Chancellor',
                'entity_type_id' => null,
                'organization_id' => self::DIOCESAN_OFFICE_ID,
                'email' => 'e.morales@stjude.example.invalid',
                'phone' => '+1 202-555-0114',
                'notes' => 'Oversees canonical archives and diocesan administration.',
                'custom_data' => ['safe_environment_status' => 'Compliant', 'preferred_language' => 'Spanish'],
            ],
            [
                'id' => self::CONTACT_PRINCIPAL_ID,
                'first_name' => 'Margaret',
                'last_name' => 'Kowalski',
                'title' => null,
                'role' => 'Principal',
                'entity_type_id' => null,
                'organization_id' => self::ACADEMY_ID,
                'email' => 'm.kowalski@academy.stjude.example.invalid',
                'phone' => '+1 202-555-0115',
                'notes' => 'Principal of St. Jude Catholic Academy (K-8).',
                'custom_data' => ['safe_environment_status' => 'Compliant', 'preferred_language' => 'English'],
            ],
            [
                'id' => self::CONTACT_YOUTH_ID,
                'first_name' => 'Daniel',
                'last_name' => 'Brooks',
                'title' => null,
                'role' => 'Director of Youth Ministry',
                'entity_type_id' => null,
                'organization_id' => self::CATHEDRAL_ID,
                'email' => 'd.brooks@cathedral.stjude.example.invalid',
                'phone' => '+1 202-555-0116',
                'notes' => 'Leads diocesan youth rally and confirmation retreats.',
                'custom_data' => ['safe_environment_status' => 'Renewal Due', 'preferred_language' => 'English'],
            ],
        ];

        foreach ($contacts as $contact) {
            Contact::withoutGlobalScopes()->updateOrCreate(
                ['id' => $contact['id']],
                [
                    ...$contact,
                    'owner_jurisdiction_id' => self::JURISDICTION_ID,
                    'jurisdiction_id' => self::JURISDICTION_ID,
                ],
            );
        }

        $clergyRecords = [
            [
                'id' => self::CLERGY_OCONNOR_ID,
                'contact_id' => self::CONTACT_FR_OCONNOR_ID,
                'status' => Clergy::STATUS_ACTIVE,
                'ordination_type' => Clergy::ORDINATION_PRIEST,
                'ordination_date' => '2008-06-07',
                'ordination_diocese' => 'Diocese of St. Jude',
                'incardination_status' => 'Incardinated',
                'incardination_diocese' => 'Diocese of St. Jude',
                'languages' => ['English', 'Spanish'],
                'faculties' => ['confession' => true, 'marriage' => true, 'preaching' => true],
                'bio' => 'Ordained in 2008; appointed Cathedral Rector in 2021.',
                'assignment' => [
                    'id' => '41000000-0000-4000-8000-000000000001',
                    'organization_id' => self::CATHEDRAL_ID,
                    'role' => ClergyAssignment::ROLE_RECTOR,
                    'start_date' => '2021-07-01',
                    'decree_number' => 'SJ-2021-014',
                ],
            ],
            [
                'id' => self::CLERGY_MENDOZA_ID,
                'contact_id' => self::CONTACT_FR_MENDOZA_ID,
                'status' => Clergy::STATUS_ACTIVE,
                'ordination_type' => Clergy::ORDINATION_PRIEST,
                'ordination_date' => '2014-05-31',
                'ordination_diocese' => 'Diocese of St. Jude',
                'incardination_status' => 'Incardinated',
                'incardination_diocese' => 'Diocese of St. Jude',
                'languages' => ['English', 'Spanish'],
                'faculties' => ['confession' => true, 'marriage' => true, 'preaching' => true],
                'bio' => 'Leads Hispanic ministry initiatives and serves as pastor of St. Francis of Assisi.',
                'assignment' => [
                    'id' => '41000000-0000-4000-8000-000000000002',
                    'organization_id' => self::ST_FRANCIS_ID,
                    'role' => ClergyAssignment::ROLE_PASTOR,
                    'start_date' => '2022-07-01',
                    'decree_number' => 'SJ-2022-008',
                ],
            ],
            [
                'id' => self::CLERGY_CHEN_ID,
                'contact_id' => self::CONTACT_DCN_CHEN_ID,
                'status' => Clergy::STATUS_ACTIVE,
                'ordination_type' => Clergy::ORDINATION_DEACON_PERMANENT,
                'ordination_date' => '2019-06-15',
                'ordination_diocese' => 'Diocese of St. Jude',
                'incardination_status' => 'Incardinated',
                'incardination_diocese' => 'Diocese of St. Jude',
                'languages' => ['English', 'Mandarin'],
                'faculties' => ['confession' => false, 'marriage' => true, 'preaching' => true],
                'bio' => 'Serves Holy Family Parish and diocesan healthcare chaplaincy.',
                'assignment' => [
                    'id' => '41000000-0000-4000-8000-000000000003',
                    'organization_id' => self::HOLY_FAMILY_ID,
                    'role' => ClergyAssignment::ROLE_DEACON,
                    'start_date' => '2019-07-01',
                    'decree_number' => 'SJ-2019-022',
                ],
            ],
        ];

        foreach ($clergyRecords as $record) {
            $assignment = $record['assignment'];
            unset($record['assignment']);

            Clergy::query()->updateOrCreate(
                ['id' => $record['id']],
                $record,
            );

            ClergyAssignment::query()->updateOrCreate(
                ['id' => $assignment['id']],
                [
                    'clergy_id' => $record['id'],
                    'organization_id' => $assignment['organization_id'],
                    'role' => $assignment['role'],
                    'start_date' => $assignment['start_date'],
                    'is_primary' => true,
                    'status' => ClergyAssignment::STATUS_ACTIVE,
                    'decree_number' => $assignment['decree_number'],
                ],
            );
        }
    }

    private function seedForms(): void
    {
        $parishForm = Form::withoutGlobalScopes()->updateOrCreate(
            ['id' => self::FORM_PARISH_ID],
            [
                'jurisdiction_id' => self::JURISDICTION_ID,
                'name' => 'Annual Parish Directory Update',
                'description' => 'Submit updated phone numbers, website links, and average weekend Mass attendance for your parish.',
                'entity_type' => 'organization',
                'fields' => ['phone', 'website', 'weekend_mass_attendance'],
                'token' => 'demo-parish-update-form-2026',
                'is_active' => true,
            ],
        );

        $ministryForm = Form::withoutGlobalScopes()->updateOrCreate(
            ['id' => self::FORM_MINISTRY_ID],
            [
                'jurisdiction_id' => self::JURISDICTION_ID,
                'name' => 'Diocesan Ministry Leader Intake',
                'description' => 'Register parish ministry coordinators and update Safe Environment compliance details.',
                'entity_type' => 'contact',
                'fields' => ['phone', 'safe_environment_status', 'preferred_language'],
                'token' => 'demo-ministry-intake-form-2026',
                'is_active' => true,
            ],
        );

        FormSubmission::query()->updateOrCreate(
            ['id' => '51000000-0000-4000-8000-000000000001'],
            [
                'form_id' => $parishForm->id,
                'entity_id' => self::CATHEDRAL_ID,
                'submitter_name' => "Rev. Michael O'Connor",
                'submitter_email' => 'fr.oconnor@cathedral.stjude.example.invalid',
                'data' => [
                    'phone' => '+1 202-555-0101',
                    'website' => 'https://cathedral.stjude.example.invalid',
                    'weekend_mass_attendance' => '1450',
                ],
                'submitted_at' => now()->subDays(4),
            ],
        );

        FormSubmission::query()->updateOrCreate(
            ['id' => '51000000-0000-4000-8000-000000000002'],
            [
                'form_id' => $ministryForm->id,
                'entity_id' => self::CONTACT_YOUTH_ID,
                'submitter_name' => 'Daniel Brooks',
                'submitter_email' => 'd.brooks@cathedral.stjude.example.invalid',
                'data' => [
                    'phone' => '+1 202-555-0116',
                    'safe_environment_status' => 'Renewal Due',
                    'preferred_language' => 'English',
                ],
                'submitted_at' => now()->subDays(2),
            ],
        );
    }

    private function seedGroups(): void
    {
        $presbyteral = Group::withoutGlobalScopes()->updateOrCreate(
            ['jurisdiction_id' => self::JURISDICTION_ID, 'slug' => 'presbyteral-council'],
            [
                'name' => 'Presbyteral Council',
                'type' => Group::TYPE_COUNCIL,
                'description' => 'Consultative body of priests advising the diocesan bishop on pastoral governance.',
                'color' => 'indigo',
                'is_active' => true,
            ],
        );

        $deanery = Group::withoutGlobalScopes()->updateOrCreate(
            ['jurisdiction_id' => self::JURISDICTION_ID, 'slug' => 'central-deanery'],
            [
                'name' => 'Central Deanery',
                'type' => Group::TYPE_DEANERY,
                'description' => 'Metropolitan parishes collaborating on shared pastoral initiatives and deanery meetings.',
                'color' => 'emerald',
                'is_active' => true,
            ],
        );

        $finance = Group::withoutGlobalScopes()->updateOrCreate(
            ['jurisdiction_id' => self::JURISDICTION_ID, 'slug' => 'diocesan-finance-council'],
            [
                'name' => 'Diocesan Finance Council',
                'type' => Group::TYPE_COUNCIL,
                'description' => 'Mandatory consultative council advising on temporal goods, budgets, and property.',
                'color' => 'blue',
                'is_active' => true,
            ],
        );

        GroupMembership::updateOrCreate(
            ['group_id' => $presbyteral->id, 'member_type' => Contact::class, 'member_id' => self::CONTACT_FR_OCONNOR_ID],
            ['role' => 'Chair', 'start_date' => '2024-07-01'],
        );
        GroupMembership::updateOrCreate(
            ['group_id' => $presbyteral->id, 'member_type' => Contact::class, 'member_id' => self::CONTACT_FR_MENDOZA_ID],
            ['role' => 'Member', 'start_date' => '2024-07-01'],
        );

        GroupMembership::updateOrCreate(
            ['group_id' => $deanery->id, 'member_type' => Organization::class, 'member_id' => self::CATHEDRAL_ID],
            ['role' => 'Deanery Seat'],
        );
        GroupMembership::updateOrCreate(
            ['group_id' => $deanery->id, 'member_type' => Organization::class, 'member_id' => self::ST_FRANCIS_ID],
            ['role' => 'Member Parish'],
        );
        GroupMembership::updateOrCreate(
            ['group_id' => $deanery->id, 'member_type' => Organization::class, 'member_id' => self::HOLY_FAMILY_ID],
            ['role' => 'Member Parish'],
        );

        GroupMembership::updateOrCreate(
            ['group_id' => $finance->id, 'member_type' => Contact::class, 'member_id' => self::CONTACT_CHANCELLOR_ID],
            ['role' => 'Secretary', 'start_date' => '2023-07-01'],
        );
        GroupMembership::updateOrCreate(
            ['group_id' => $finance->id, 'member_type' => Contact::class, 'member_id' => self::CONTACT_PRINCIPAL_ID],
            ['role' => 'Member', 'start_date' => '2025-01-01'],
        );
    }

    private function seedFormation(User $user): void
    {
        $catechist = FormationProgram::withoutGlobalScopes()->updateOrCreate(
            ['jurisdiction_id' => self::JURISDICTION_ID, 'code' => 'CAT-101'],
            [
                'title' => 'Basic Catechist Certification',
                'type' => FormationProgram::TYPE_CERTIFICATION,
                'category' => 'Catechesis',
                'description' => 'Foundational theology, scripture, and methodology certification for parish catechists and DREs.',
                'credit_hours' => 18.00,
                'validity_months' => 36,
                'grants_certification_name' => 'Basic Catechist Certificate',
                'default_location' => 'Diocesan Pastoral Center',
                'sponsoring_office' => 'Office of Evangelization & Catechesis',
                'is_active' => true,
            ],
        );

        $teacher = FormationProgram::withoutGlobalScopes()->updateOrCreate(
            ['jurisdiction_id' => self::JURISDICTION_ID, 'code' => 'EDU-201'],
            [
                'title' => 'Catholic School Teacher Religion Certification',
                'type' => FormationProgram::TYPE_CERTIFICATION,
                'category' => 'Catholic Schools',
                'description' => 'Continuing formation in Catholic doctrine and pedagogy for elementary and secondary school educators.',
                'credit_hours' => 24.00,
                'validity_months' => 60,
                'grants_certification_name' => 'Catholic School Religion Certificate',
                'default_location' => 'St. Jude Catholic Academy',
                'sponsoring_office' => 'Office of Catholic Schools',
                'is_active' => true,
            ],
        );

        $safeEnv = FormationProgram::withoutGlobalScopes()->updateOrCreate(
            ['jurisdiction_id' => self::JURISDICTION_ID, 'code' => 'SE-100'],
            [
                'title' => 'Safe Environment & Pastoral Boundaries Refresher',
                'type' => FormationProgram::TYPE_CONTINUING_ED,
                'category' => 'Safe Environment',
                'description' => 'Required USCCB Charter training renewal for parish and school employees and volunteers.',
                'credit_hours' => 3.00,
                'validity_months' => 36,
                'grants_certification_name' => 'Safe Environment Renewal',
                'default_location' => 'Diocesan Pastoral Center',
                'sponsoring_office' => 'Office of Safe Environment',
                'is_active' => true,
            ],
        );

        $catSession = FormationSession::withoutGlobalScopes()->updateOrCreate(
            ['formation_program_id' => $catechist->id, 'title' => 'Spring 2027 Cohort'],
            [
                'jurisdiction_id' => self::JURISDICTION_ID,
                'start_at' => now()->addDays(21)->setTime(9, 0),
                'end_at' => now()->addDays(21)->setTime(15, 0),
                'location' => 'Diocesan Pastoral Center',
                'instructor' => 'Dr. Elena Morales',
                'capacity' => 40,
                'status' => 'scheduled',
            ],
        );

        FormationSession::withoutGlobalScopes()->updateOrCreate(
            ['formation_program_id' => $safeEnv->id, 'title' => 'Winter 2027 Online & In-Person Workshop'],
            [
                'jurisdiction_id' => self::JURISDICTION_ID,
                'start_at' => now()->addDays(12)->setTime(18, 0),
                'end_at' => now()->addDays(12)->setTime(21, 0),
                'location' => 'Diocesan Pastoral Center',
                'instructor' => 'Office of Safe Environment',
                'capacity' => 75,
                'status' => 'scheduled',
            ],
        );

        $enr1 = FormationEnrollment::withoutGlobalScopes()->updateOrCreate(
            ['formation_program_id' => $catechist->id, 'contact_id' => self::CONTACT_YOUTH_ID],
            [
                'jurisdiction_id' => self::JURISDICTION_ID,
                'formation_session_id' => $catSession->id,
                'status' => FormationEnrollment::STATUS_COMPLETED,
                'enrolled_at' => now()->subMonths(6)->toDateString(),
                'completed_at' => now()->subMonths(5)->toDateString(),
                'hours_earned' => 18.00,
            ],
        );

        $enr2 = FormationEnrollment::withoutGlobalScopes()->updateOrCreate(
            ['formation_program_id' => $teacher->id, 'contact_id' => self::CONTACT_PRINCIPAL_ID],
            [
                'jurisdiction_id' => self::JURISDICTION_ID,
                'status' => FormationEnrollment::STATUS_COMPLETED,
                'enrolled_at' => now()->subYears(2)->toDateString(),
                'completed_at' => now()->subMonths(20)->toDateString(),
                'hours_earned' => 24.00,
            ],
        );

        $enr3 = FormationEnrollment::withoutGlobalScopes()->updateOrCreate(
            ['formation_program_id' => $safeEnv->id, 'contact_id' => self::CONTACT_YOUTH_ID],
            [
                'jurisdiction_id' => self::JURISDICTION_ID,
                'status' => FormationEnrollment::STATUS_COMPLETED,
                'enrolled_at' => now()->subMonths(35)->toDateString(),
                'completed_at' => now()->subMonths(34)->toDateString(),
                'hours_earned' => 3.00,
            ],
        );

        ContactCertification::withoutGlobalScopes()->updateOrCreate(
            ['formation_enrollment_id' => $enr1->id],
            [
                'jurisdiction_id' => self::JURISDICTION_ID,
                'contact_id' => self::CONTACT_YOUTH_ID,
                'formation_program_id' => $catechist->id,
                'name' => 'Basic Catechist Certificate',
                'category' => 'Catechesis',
                'issuing_body' => 'Office of Evangelization & Catechesis',
                'certificate_number' => 'SJ-CAT-2026-041',
                'issued_at' => now()->subMonths(5)->toDateString(),
                'expires_at' => now()->addMonths(31)->toDateString(),
                'credit_hours' => 18.00,
                'status' => ContactCertification::STATUS_ACTIVE,
                'issued_by' => $user->id,
            ],
        );

        ContactCertification::withoutGlobalScopes()->updateOrCreate(
            ['formation_enrollment_id' => $enr2->id],
            [
                'jurisdiction_id' => self::JURISDICTION_ID,
                'contact_id' => self::CONTACT_PRINCIPAL_ID,
                'formation_program_id' => $teacher->id,
                'name' => 'Catholic School Religion Certificate',
                'category' => 'Catholic Schools',
                'issuing_body' => 'Office of Catholic Schools',
                'certificate_number' => 'SJ-EDU-2025-019',
                'issued_at' => now()->subMonths(20)->toDateString(),
                'expires_at' => now()->addMonths(40)->toDateString(),
                'credit_hours' => 24.00,
                'status' => ContactCertification::STATUS_ACTIVE,
                'issued_by' => $user->id,
            ],
        );

        ContactCertification::withoutGlobalScopes()->updateOrCreate(
            ['formation_enrollment_id' => $enr3->id],
            [
                'jurisdiction_id' => self::JURISDICTION_ID,
                'contact_id' => self::CONTACT_YOUTH_ID,
                'formation_program_id' => $safeEnv->id,
                'name' => 'Safe Environment Renewal',
                'category' => 'Safe Environment',
                'issuing_body' => 'Office of Safe Environment',
                'certificate_number' => 'SJ-SE-2024-112',
                'issued_at' => now()->subMonths(34)->toDateString(),
                'expires_at' => now()->addDays(45)->toDateString(),
                'credit_hours' => 3.00,
                'status' => ContactCertification::STATUS_ACTIVE,
                'issued_by' => $user->id,
            ],
        );
    }

    private function seedCalendarEvents(User $user): void
    {
        $events = [
            [
                'title' => 'Presbyteral Council Meeting',
                'description' => 'Quarterly gathering of the diocesan presbyteral council with Bishop Alvarez.',
                'start_at' => now()->addDays(3)->startOfDay(),
                'location' => 'Diocesan Pastoral Center',
                'category' => 'diocesan',
            ],
            [
                'title' => 'Diocesan Youth Rally',
                'description' => 'Annual gathering for high school youth groups across the Diocese of St. Jude.',
                'start_at' => now()->addDays(10)->startOfDay(),
                'location' => 'Cathedral of St. Jude',
                'category' => 'formation',
            ],
            [
                'title' => 'Safe Environment Coordinator Workshop',
                'description' => 'Compliance refresher and audit preparation for parish and school coordinators.',
                'start_at' => now()->addDays(16)->startOfDay(),
                'location' => 'St. Jude Catholic Academy',
                'category' => 'staff',
            ],
            [
                'title' => 'Rite of Election & Call to Continuing Conversion',
                'description' => 'Celebration welcoming catechumens and candidates from all parishes.',
                'start_at' => now()->addDays(24)->startOfDay(),
                'location' => 'Cathedral of St. Jude',
                'category' => 'sacramental',
            ],
        ];

        foreach ($events as $event) {
            $savedEvent = CalendarEvent::withoutGlobalScopes()->updateOrCreate(
                [
                    'jurisdiction_id' => self::JURISDICTION_ID,
                    'title' => $event['title'],
                ],
                [
                    ...$event,
                    'jurisdiction_id' => self::JURISDICTION_ID,
                    'all_day' => true,
                    'created_by' => $user->id,
                ],
            );

            if ($event['title'] === 'Presbyteral Council Meeting') {
                $attendees = [
                    [
                        'contact_id' => self::CONTACT_FR_OCONNOR_ID,
                        'status' => CalendarEventAttendee::STATUS_ATTENDED,
                        'checked_in_at' => now()->subMinutes(15),
                        'notes' => 'Chairing session',
                    ],
                    [
                        'contact_id' => self::CONTACT_FR_MENDOZA_ID,
                        'status' => CalendarEventAttendee::STATUS_RSVP_YES,
                        'checked_in_at' => null,
                        'notes' => null,
                    ],
                    [
                        'contact_id' => self::CONTACT_CHANCELLOR_ID,
                        'status' => CalendarEventAttendee::STATUS_INVITED,
                        'checked_in_at' => null,
                        'notes' => 'Recording minutes',
                    ],
                ];

                foreach ($attendees as $row) {
                    CalendarEventAttendee::withoutGlobalScopes()->updateOrCreate(
                        [
                            'calendar_event_id' => $savedEvent->id,
                            'contact_id' => $row['contact_id'],
                        ],
                        [
                            'jurisdiction_id' => self::JURISDICTION_ID,
                            'status' => $row['status'],
                            'checked_in_at' => $row['checked_in_at'],
                            'notes' => $row['notes'],
                        ],
                    );
                }
            }
        }
    }
}
