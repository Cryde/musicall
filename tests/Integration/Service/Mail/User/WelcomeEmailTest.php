<?php declare(strict_types=1);

namespace App\Tests\Integration\Service\Mail\User;

use App\Service\Mail\User\WelcomeEmail;
use App\Tests\Integration\Service\Mail\EmailTestCase;
use Symfony\Component\Mime\Address;

class WelcomeEmailTest extends EmailTestCase
{
    public function test_the_french_email(): void
    {
        self::getContainer()->get(WelcomeEmail::class)->send('to@example.com', 'jane', 'fr');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com', 'jane')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'user-welcome-email');
        self::assertSame('Bienvenue sur MusicAll, jane ! 🎸', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="fr"');
        self::assertSame(<<<'TEXT'
            Ton aventure musicale commence

            Bienvenue jane ! 🎉

            Tu fais maintenant partie de la communauté MusicAll !

            Comment bien démarrer ?
            🎤 Complète ton profil : ajoute ta photo et présente-toi à la communauté sur le forum
            🔍 Explore les annonces : trouve des musiciens près de chez toi pour jammer ou monter un groupe
            🎵 Partage une découverte : fais découvrir un artiste ou un morceau qui te plaît
            📚 Parcours les cours : progresse grâce à ceux que la communauté partage
            🎓 Trouve un professeur : découvre les professeurs de musique près de chez toi pour progresser à ton rythme
            👨‍🏫 Tu enseignes ? Crée ton profil professeur et partage ton expertise avec la communauté

            Découvrir MusicAll (http://localhost/)

            Trouver un professeur (http://localhost/rechercher-un-professeur)

            Devenir professeur (http://localhost/user/services)

            À très vite ! 🎵

            L'équipe MusicAll
            TEXT, $email->getTextBody());
    }

    public function test_the_english_email(): void
    {
        self::getContainer()->get(WelcomeEmail::class)->send('to@example.com', 'jane', 'en');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com', 'jane')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'user-welcome-email');
        self::assertSame('Welcome to MusicAll, jane! 🎸', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="en"');
        self::assertSame(<<<'TEXT'
            Your musical adventure starts here

            Welcome jane! 🎉

            You're now part of the MusicAll community!

            How to get started
            🎤 Complete your profile: add your photo and introduce yourself to the community on the forum
            🔍 Browse the ads: find musicians near you to jam with or start a band
            🎵 Share a discovery: tell others about an artist or a song you love
            📚 Browse the lessons: improve with lessons shared by the community
            🎓 Find a teacher: discover music teachers near you and learn at your own pace
            👨‍🏫 Do you teach? Create your teacher profile and share your expertise with the community

            Discover MusicAll (http://localhost/en)

            Find a teacher (http://localhost/en/find-a-teacher)

            Become a teacher (http://localhost/user/services)

            See you soon! 🎵

            The MusicAll team
            TEXT, $email->getTextBody());
    }
}
