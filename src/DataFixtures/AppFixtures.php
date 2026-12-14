<?php

namespace App\DataFixtures;

use App\Entity\Contestant;
use App\Entity\Official;
use App\Entity\Registration;
use DateTimeImmutable;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    public const string ADMIN_PASSWORD = 'testtest';
    public const string CLUB_PASSWORD = 'password';

    private const array CLUBS = [
        ['club1@example.com', 'JC Erfurt', 'DE', 6, 2, 0],
        ['club2@example.com', 'Judo Club Wien', 'AT', 4, 1, 2],
        ['club3@example.com', 'Judo Praha', 'CZ', 3, 1, 0],
        ['club4@example.com', 'Empty Club', 'DE', 0, 0, 0],
    ];

    private const array WEIGHT_CATEGORIES = ['-40', '-44', '-48', '-52', '-57', '-63', '-70', '+70', '-78', '+78', 'camp_only'];
    private const array ITC_SELECTIONS = ['none', 'pack-A', 'pack-B', 'pack-C', 'pack-D'];
    private const array OFFICIAL_ROLES = ['trainer', 'physio', 'referee', 'other'];

    /**
     * @param list<string> $adminEmails
     */
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        #[Autowire('%app.season_reset.keep_emails%')]
        private readonly array $adminEmails,
        #[Autowire('%app.year%')]
        private readonly int $year,
        #[Autowire('%app.deadline%')]
        private readonly string $deadline,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        foreach ($this->adminEmails as $email) {
            $manager->persist($this->createRegistration($email, 'Thüringer Judoverband', 'DE', ['ROLE_ADMIN'], self::ADMIN_PASSWORD));
        }

        $lateContestants = [];
        $index = 0;
        foreach (self::CLUBS as [$email, $club, $country, $contestantCount, $officialCount, $lateCount]) {
            $registration = $this->createRegistration($email, $club, $country, [], self::CLUB_PASSWORD);
            $manager->persist($registration);

            for ($i = 0; $i < $contestantCount + $lateCount; $i++) {
                $contestant = new Contestant();
                $contestant->setFirstName('Contestant ' . ($i + 1));
                $contestant->setLastName($club);
                $contestant->setYear($this->year - 15 - $index % 6);
                $contestant->setAgeCategory($index % 2 === 0 ? 'cadet' : 'junior');
                $contestant->setWeightCategory(self::WEIGHT_CATEGORIES[$index % count(self::WEIGHT_CATEGORIES)]);
                $contestant->setItcSelection(self::ITC_SELECTIONS[$index % count(self::ITC_SELECTIONS)]);
                $registration->addContestant($contestant);
                $manager->persist($contestant);
                if ($i >= $contestantCount) {
                    $lateContestants[] = $contestant;
                }
                $index++;
            }

            for ($i = 0; $i < $officialCount; $i++) {
                $official = new Official();
                $official->setFirstName('Official ' . ($i + 1));
                $official->setLastName($club);
                $official->setRole(self::OFFICIAL_ROLES[$index % count(self::OFFICIAL_ROLES)]);
                $official->setGender($index % 2 === 0 ? 'male' : 'female');
                $official->setItcSelection(self::ITC_SELECTIONS[$index % count(self::ITC_SELECTIONS)]);
                $registration->addOfficial($official);
                $manager->persist($official);
                $index++;
            }
        }

        $manager->flush();

        // createdAt is overwritten on persist, so late entries have to be backdated after the insert.
        $afterDeadline = new DateTimeImmutable($this->deadline)->modify('+1 day');
        foreach ($lateContestants as $contestant) {
            $contestant->setCreatedAt($afterDeadline);
        }
        $manager->flush();
    }

    /**
     * @param list<string> $roles
     */
    private function createRegistration(string $email, string $club, string $country, array $roles, string $password): Registration
    {
        $registration = new Registration();
        $registration->setEmail($email);
        $registration->setRoles($roles);
        $registration->setClub($club);
        $registration->setFirstName('Test');
        $registration->setLastName($club);
        $registration->setCountry($country);
        $registration->setTimestamp(new DateTimeImmutable());
        $registration->setIsVerified(true);
        $registration->setInvoiceAddress($club . "\nMusterstraße 1\n12345 Musterstadt");
        $registration->setPassword($this->passwordHasher->hashPassword($registration, $password));

        return $registration;
    }
}
