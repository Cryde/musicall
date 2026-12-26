<template>
  <div class="py-10 md:py-20">
    <div class="max-w-4xl mx-auto bg-surface-0 dark:bg-surface-900 p-6 md:p-12 rounded-3xl">
      <h1 class="text-3xl font-bold text-surface-900 dark:text-surface-0 mb-8">
        Privacy policy
      </h1>

      <p class="text-surface-600 dark:text-surface-300 mb-6">
        Last updated: {{ lastUpdate }}
      </p>

      <div class="prose dark:prose-invert max-w-none space-y-8">
        <section>
          <h2 class="text-xl font-semibold text-surface-900 dark:text-surface-0 mb-4">
            1. Data controller
          </h2>
          <p class="text-surface-600 dark:text-surface-300">
            The controller of your personal data is Jérémy Tonneau, publisher of the MusicAll website and the MusicAll mobile app. The website and the app give access to the same service and the same account: this policy applies to both, and your rights are the same whichever one you use.
          </p>
          <p class="text-surface-600 dark:text-surface-300 mt-4">
            Contact: <a href="mailto:contact@musicall.com" class="text-primary hover:text-primary-emphasis">contact@musicall.com</a>
          </p>
          <p class="text-surface-600 dark:text-surface-300 mt-4">
            No data protection officer has been appointed, as an appointment is not required given the nature and volume of the processing carried out.
          </p>
        </section>

        <section>
          <h2 class="text-xl font-semibold text-surface-900 dark:text-surface-0 mb-4">
            2. Data we process
          </h2>
          <ul class="list-disc list-inside text-surface-600 dark:text-surface-300 space-y-2">
            <li><strong>Account</strong>: email address, username, password (stored in hashed form)</li>
            <li><strong>Log in with Google</strong> (if you choose this way of logging in): Google account identifier and the associated email address</li>
            <li><strong>Profile</strong>: profile picture, cover image, biography, instruments, musical genres, location, links to your social networks, musician and teacher directory listings</li>
            <li><strong>Public content</strong>: publications, lessons, galleries, comments, forum posts, ads, votes and view counters</li>
            <li><strong>Private messages</strong> exchanged with other users</li>
            <li><strong>Band Space</strong>: notes, tasks and their comments, calendar entries, setlists, uploaded files, band chat messages (including the photos and voice notes sent there), finance entries (labels, amounts, categories, due dates, splits), invitations, memberships and the space's activity log</li>
            <li><strong>Notifications</strong> and your preferences for emails and push notifications</li>
            <li><strong>Mobile app, push notifications</strong> (if you allow them on your phone): a device identifier provided by Firebase Cloud Messaging, your phone's operating system (Android or iOS), the date it was registered and the last time it was seen. It is used only to deliver notifications to your phone</li>
            <li><strong>Mobile app, microphone and photos</strong>: the microphone is used only while you record a voice note or dictate text, at your request. Dictation goes through your phone's speech recognition service (on Android, usually Google's; on iPhone, Apple's), under that service's own terms: MusicAll only receives the resulting text. Photos are read only when you choose one to send</li>
            <li><strong>Musician and band search</strong>: your search criteria (type, instrument, genres, city), the number of results returned and, for assisted search, the free text you enter. These searches are recorded with no link to your account, to show frequent searches and improve the service</li>
            <li><strong>Technical data</strong>: IP address, server logs, application error reports</li>
            <li><strong>Audience measurement</strong>: aggregated visit statistics, without cookies</li>
            <li><strong>Where your sign-up came from</strong> (when you create your account on the website): the campaign that brought you, as the link you followed names it (the utm_source, utm_medium and utm_campaign parameters), and the site you came from, reduced to its domain name, without the address of the page. The page keeps them in memory for the length of your visit, without cookies or storage in your browser, and they are recorded with your account if it is created during that visit, for statistics only. During a Google or Apple sign-in, they travel in the sign-in link and are kept on our servers for a few minutes, until the sign-in completes</li>
            <li><strong>Platform used</strong> (when you are logged in): for each day you use MusicAll, whether it was on the website, the iOS app or the Android app, with the version of the app. Nothing else is attached to it, no IP address and no information about your browser or your phone. It is used only for statistics and to know which versions of the app are still in use</li>
          </ul>
          <p class="text-surface-600 dark:text-surface-300 mt-4">
            Your IP address is used to secure the service and to limit the rate of requests, and it appears in the server logs. It is not stored in the database: votes and view counters rely on a hashed identifier that cannot be traced back to your address. Recorded searches carry a hashed identifier that changes every day: it is used to count distinct people without making it possible to link your searches from one day to the next.
          </p>
        </section>

        <section>
          <h2 class="text-xl font-semibold text-surface-900 dark:text-surface-0 mb-4">
            3. Purposes and legal bases
          </h2>
          <ul class="list-none text-surface-600 dark:text-surface-300 space-y-2">
            <li>Creating and managing your account, and enabling you to use the site and Band Space: <strong>performance of a contract</strong> (Art. 6(1)(b) GDPR)</li>
            <li>Enabling you to log in with your Google account: <strong>performance of a contract</strong></li>
            <li>Securing the service, preventing abuse and spam, limiting the rate of requests: <strong>legitimate interest</strong> (Art. 6(1)(f))</li>
            <li>Detecting and fixing technical errors: <strong>legitimate interest</strong></li>
            <li>Measuring the site's audience in aggregate in order to improve it: <strong>legitimate interest</strong></li>
            <li>Knowing which campaigns and which sites bring sign-ups, for statistics: <strong>legitimate interest</strong></li>
            <li>Knowing on which platforms and with which versions of the app MusicAll is used, for statistics and to maintain the app: <strong>legitimate interest</strong></li>
            <li>Interpreting your natural language musician search to turn it into filters: <strong>legitimate interest</strong></li>
            <li>Recording musician and band searches, with no link to your account, to show frequent searches and improve search: <strong>legitimate interest</strong></li>
            <li>Sending you the emails your account needs to work (address verification, password reset, invitations): <strong>performance of a contract</strong></li>
            <li>Sending you emails about your activity (replies, comments, messages received, digests, site news), which you can turn off at any time in your settings: <strong>legitimate interest</strong></li>
            <li>Sending you promotional emails: <strong>consent</strong> (Art. 6(1)(a)), off by default and can be withdrawn at any time</li>
            <li>Sending you push notifications in the mobile app (messages, band chat, mentions, tasks, calendar, etc.): <strong>consent</strong> (Art. 6(1)(a)), given when you allow notifications on your phone. You can turn them off category by category in your notification settings, or entirely in your phone's settings</li>
            <li>Handling content reports and documenting moderation decisions: <strong>legal obligation</strong></li>
          </ul>
        </section>

        <section>
          <h2 class="text-xl font-semibold text-surface-900 dark:text-surface-0 mb-4">
            4. Band Space, a shared space
          </h2>
          <p class="text-surface-600 dark:text-surface-300 mb-4">
            A Band Space is a private workspace shared between the members of a band.
          </p>
          <ul class="list-disc list-inside text-surface-600 dark:text-surface-300 space-y-2">
            <li>Any content added to a Band Space is accessible to all members of that space. By joining a space, you accept this visibility.</li>
            <li>The administrator of the space has access to all its content and manages members and invitations.</li>
            <li>Finance entries marked as personal are visible to all members of the space. They are only left out of the band's totals and charts, and can only be edited by their author. So do not enter anything in this module that you do not want to share with the other members.</li>
            <li>Data added to a Band Space is not sold, not used for advertising and not used for profiling. The publisher only accesses it when this is strictly necessary for the operation or security of the service, or to comply with a legal obligation.</li>
            <li>When you leave a space, the content you added stays there, so that the band's work remains consistent. Your recurring personal finance entries are deactivated and their future scheduled occurrences are deleted.</li>
            <li>When you delete your account, you leave each of your spaces: your Band Space content stays in place, attached to an anonymous identifier. If you were the only administrator of a space, its longest-standing member becomes administrator; if you were its only member, the space is scheduled for deletion, with the same 30-day period.</li>
            <li>An administrator can delete a Band Space. Deletion is not immediate: the space remains accessible for 30 days, so that each member can retrieve their files, and an administrator can cancel the deletion during that period. After the 30 days, the space and all its content, files included, are permanently deleted. Members are informed as soon as a deletion is scheduled or cancelled.</li>
            <li>A file deleted from a Band Space is immediately removed from the space and is no longer accessible to its members. It is permanently erased from our servers 30 days later.</li>
          </ul>
        </section>

        <section>
          <h2 class="text-xl font-semibold text-surface-900 dark:text-surface-0 mb-4">
            5. Recipients and processors
          </h2>
          <ul class="list-none text-surface-600 dark:text-surface-300 space-y-2">
            <li><strong>Scaleway SAS</strong>: server hosting and file storage, France (EU)</li>
            <li><strong>Amazon Web Services</strong>: storage of encrypted backups, Europe (Paris) region, France (EU)</li>
            <li><strong>Brevo</strong>: sending of transactional emails, France (EU)</li>
            <li><strong>Sentry</strong>: detection of application errors</li>
            <li><strong>Google Ireland Limited</strong>: logging in with a Google account, if you use it, Ireland (EU)</li>
            <li><strong>Google (Firebase Cloud Messaging)</strong>: delivery of push notifications to your phone, if you have allowed them. Google Ireland Limited, with servers that may be located outside the European Union, in particular in the United States. A push notification contains its title and its text: for a private message or a band chat message, that is the sender's name and an excerpt of the message, at most 140 characters, which therefore passes through Google's servers on its way to your phone</li>
            <li><strong>OpenAI</strong>: interpretation of the free text of the assisted musician search, United States</li>
            <li><strong>Google / YouTube</strong>, <strong>Spotify</strong> and <strong>SoundCloud</strong>: playback of the videos and tracks embedded in some pages</li>
            <li><strong>Google Fonts</strong>: supply of the fonts used by the site and the app</li>
          </ul>
          <p class="text-surface-600 dark:text-surface-300 mt-4">
            The Spotify and SoundCloud players, and the YouTube videos shown on musician and teacher profiles, are only loaded when you click to play them. However, the videos of video publications and the videos embedded in the body of an article are loaded as soon as the page opens, as are the Google Fonts: your browser then sends your IP address to these platforms without any action on your part.
          </p>
          <p class="text-surface-600 dark:text-surface-300 mt-4">
            No personal data is sold, rented or transferred to third parties for advertising or commercial purposes.
          </p>
        </section>

        <section>
          <h2 class="text-xl font-semibold text-surface-900 dark:text-surface-0 mb-4">
            6. Transfers outside the European Union
          </h2>
          <p class="text-surface-600 dark:text-surface-300">
            Your account data, your content and your files are hosted and backed up in the European Union: the servers and the files with Scaleway in France, the backups with Amazon Web Services in the Europe (Paris) region. Backups are encrypted before they are sent: the host only has access to unreadable data.
          </p>
          <p class="text-surface-600 dark:text-surface-300 mt-4">
            Three kinds of processing fall outside this framework. The text you enter in the assisted musician search is sent to OpenAI, whose servers are located in the United States, to be turned into search filters. The mobile app's push notifications, and the message excerpt they may contain, pass through Firebase Cloud Messaging, whose servers may be located in the United States: Google covers these transfers with the EU-U.S. Data Privacy Framework, which Google LLC has joined, and with the European Commission's standard contractual clauses. And when an external video, audio player or font is loaded, your browser or the app communicates directly with Google, Spotify or SoundCloud, whose servers may be located outside the European Union.
          </p>
        </section>

        <section>
          <h2 class="text-xl font-semibold text-surface-900 dark:text-surface-0 mb-4">
            7. Retention periods
          </h2>
          <ul class="list-none text-surface-600 dark:text-surface-300 space-y-2">
            <li><strong>Account and associated content:</strong> kept as long as your account is active</li>
            <li><strong>After your account is deleted:</strong> your personal data is anonymised immediately, and the anonymised record is kept to preserve the consistency of public content and Band Spaces</li>
            <li><strong>Web server access logs:</strong> 52 days</li>
            <li><strong>System logs:</strong> 90 days at most</li>
            <li><strong>Application logs:</strong> 10 days</li>
            <li><strong>Backups:</strong> 1 year</li>
            <li><strong>Replaced versions of a Band Space file:</strong> 30 days</li>
            <li><strong>Deleted Band Space files:</strong> 30 days, then permanent erasure</li>
            <li><strong>Deleted Band Space:</strong> 30 days, then permanent erasure of the space and all its content</li>
            <li><strong>Musician and band searches:</strong> 6 months, then permanent erasure</li>
            <li><strong>Platform used each day:</strong> 13 months, then permanent erasure, or as soon as your account is deleted</li>
            <li><strong>Device identifier for push notifications:</strong> deleted when you log out of the app on that device, when your account is deleted or suspended, or as soon as Firebase tells us it is no longer valid (app uninstalled, notifications revoked)</li>
            <li><strong>Data kept on your phone by the app:</strong> erased when you log out, see section 11</li>
            <li><strong>Audience statistics:</strong> kept in aggregated form, not linked to any individual</li>
          </ul>
        </section>

        <section>
          <h2 class="text-xl font-semibold text-surface-900 dark:text-surface-0 mb-4">
            8. Your rights
          </h2>
          <p class="text-surface-600 dark:text-surface-300">
            Under the GDPR, you have the right of access, rectification, erasure, restriction, objection and portability, as well as the right to withdraw your consent at any time for the processing that relies on it.
          </p>
          <p class="text-surface-600 dark:text-surface-300 mt-4">
            You can delete your account directly from your profile settings, on the website and in the app alike: the
            <router-link :to="{ name: 'app_account_deletion' }" class="text-primary hover:text-primary-emphasis">Delete your account</router-link>
            page explains the steps, including if you can no longer log in, and what is deleted or kept. For any other right, including to obtain a copy of your data, write to
            <a href="mailto:contact@musicall.com" class="text-primary hover:text-primary-emphasis">contact@musicall.com</a>: these requests are handled manually, as no automatic export is available yet. We reply within one month.
          </p>
        </section>

        <section>
          <h2 class="text-xl font-semibold text-surface-900 dark:text-surface-0 mb-4">
            9. Cookies
          </h2>
          <p class="text-surface-600 dark:text-surface-300 mb-4">
            MusicAll only sets the cookies it needs to work:
          </p>
          <ul class="list-none text-surface-600 dark:text-surface-300 space-y-2">
            <li><strong>jwt_hp</strong> and <strong>jwt_s</strong>: keep you logged in (1 hour)</li>
            <li><strong>refresh_token</strong>: renews your session without asking for your password again (30 days)</li>
            <li><strong>__Secure-mercure_access_token</strong>: receives notifications in real time (1 hour)</li>
            <li><strong>__Host-email_confirmation</strong>: logs you in when you confirm your email address from the same browser (7 days, deleted once the session is open)</li>
            <li><strong>PHPSESSID</strong>: technical server session (for the length of your visit)</li>
            <li><strong>is_dark_mode</strong>: remembers the light or dark theme you chose (1 year)</li>
          </ul>
          <p class="text-surface-600 dark:text-surface-300 mt-4">
            MusicAll sets no advertising, profiling or cross-site tracking cookies, and audience measurement works without cookies. The campaign and the site your visit came from (see section 2) are kept neither in a cookie nor in your browser's storage. The external content described in section 5 may, however, set its own cookies when it is loaded.
          </p>
          <p class="text-surface-600 dark:text-surface-300 mt-4">
            The mobile app sets no cookies and contains no audience measurement or advertising tools: your session is kept in your phone's secure storage (see section 11).
          </p>
        </section>

        <section>
          <h2 class="text-xl font-semibold text-surface-900 dark:text-surface-0 mb-4">
            10. Minimum age
          </h2>
          <p class="text-surface-600 dark:text-surface-300">
            Registration on MusicAll is restricted to people aged 15 or over.
          </p>
        </section>

        <section>
          <h2 class="text-xl font-semibold text-surface-900 dark:text-surface-0 mb-4">
            11. Security
          </h2>
          <p class="text-surface-600 dark:text-surface-300">
            Communication with the site is encrypted (HTTPS). Passwords are stored in hashed form. Access to the content of a Band Space is restricted to its members. The database is backed up daily, and the backups are encrypted. Uploaded files benefit from a versioning mechanism.
          </p>
          <p class="text-surface-600 dark:text-surface-300 mt-4">
            On your phone, the app keeps your session in the system's secure storage. So that you can view some of your Band Spaces' content offline, it also keeps on the phone the content you viewed most recently, the files you choose to make available offline and the messages written offline that are waiting to be sent. All of this is erased when you log out of the app, as is the device identifier used for push notifications.
          </p>
          <p class="text-surface-600 dark:text-surface-300 mt-4">
            As no system is infallible, we recommend that you use a unique password for your MusicAll account.
          </p>
        </section>

        <section>
          <h2 class="text-xl font-semibold text-surface-900 dark:text-surface-0 mb-4">
            12. Complaints
          </h2>
          <p class="text-surface-600 dark:text-surface-300 mb-4">
            If you believe that the processing of your data does not comply with the regulations, you can lodge a complaint with the Belgian Data Protection Authority:
          </p>
          <ul class="list-none text-surface-600 dark:text-surface-300 space-y-2">
            <li><strong>Data Protection Authority (Autorité de protection des données, APD)</strong></li>
            <li>Rue de la Presse 35, 1000 Brussels, Belgium</li>
            <li><a href="mailto:contact@apd-gba.be" class="text-primary hover:text-primary-emphasis">contact@apd-gba.be</a></li>
            <li><a href="https://www.autoriteprotectiondonnees.be" class="text-primary hover:text-primary-emphasis" target="_blank" rel="noopener">www.autoriteprotectiondonnees.be</a></li>
          </ul>
          <p class="text-surface-600 dark:text-surface-300 mt-4">
            If you live in another Member State of the European Union, you can also lodge a complaint with the supervisory authority of your country of residence.
          </p>
        </section>

        <section>
          <h2 class="text-xl font-semibold text-surface-900 dark:text-surface-0 mb-4">
            13. Contact
          </h2>
          <p class="text-surface-600 dark:text-surface-300">
            <a href="mailto:contact@musicall.com" class="text-primary hover:text-primary-emphasis">contact@musicall.com</a>
          </p>
        </section>
      </div>
    </div>
  </div>
</template>

<script setup>
// The English version of ../Privacy.vue: change both together, i18n/legalPages.test.js checks that
// they keep the same markup.
import { useTitle } from '@vueuse/core'

useTitle('Privacy policy - MusicAll')

const lastUpdate = '26 December 2026'
</script>
