<?php
require_once __DIR__ . '/../provider-http.php';
require_once __DIR__ . '/../contact-imports.php';
/**
 * Google Workspace Integration
 * Gmail, Calendar, Drive, Contacts, Meet, Docs
 */
class GoogleWorkspace
{
    private $transport;
    private $clientId;
    private $clientSecret;
    private $redirectUri;
    private $accessToken;
    private $baseUrl = 'https://www.googleapis.com/oauth2/v1';

    public function __construct($clientId, $clientSecret, $redirectUri, $accessToken = '', $transport = null)
    {
        $this->clientId = $clientId;
        $this->clientSecret = $clientSecret;
        $this->redirectUri = $redirectUri;
        $this->accessToken = $accessToken;
        $this->transport = $transport;
    }

    public function getAuthUrl($scope)
    {
        $params = [
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'scope' => $scope,
            'response_type' => 'code',
            'access_type' => 'offline',
            'prompt' => 'consent'
        ];
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
    }

    public function exchangeCode($code)
    {
        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'code' => $code,
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'redirect_uri' => $this->redirectUri,
                'grant_type' => 'authorization_code'
            ])
        ]);
        $response = curl_exec($ch);
        unset($ch);
        $data = json_decode($response, true);
        return [
            'access_token' => $data['access_token'] ?? '',
            'refresh_token' => $data['refresh_token'] ?? '',
            'expires_in' => $data['expires_in'] ?? 3600
        ];
    }

    public function apiCall($endpoint, $method = 'GET', $data = [])
    {
        if (!str_starts_with($endpoint,'/') || str_starts_with($endpoint,'//')) throw new InvalidArgumentException('Invalid API endpoint');
        $body=in_array($method,['POST','PATCH','PUT'],true) ? json_encode($data,JSON_THROW_ON_ERROR) : null;
        return ProviderHttp::json('https://www.googleapis.com'.$endpoint,$method,['Authorization: Bearer '.$this->accessToken,'Content-Type: application/json'],$body,$this->transport);
    }

    // ─── Gmail ───
    public function sendEmail($to, $subject, $body, $fromEmail = '', $attachments = [])
    {
        $email = [
            'raw' => $this->createRawEmail($to, $subject, $body, $fromEmail, $attachments)
        ];
        return $this->apiCall('/gmail/v1/users/me/messages/send', 'POST', $email);
    }

    private function createRawEmail($to, $subject, $body, $from, $attachments)
    {
        $boundary = uniqid();
        $headers = "From: " . ($from ?: 'me') . "\r\n";
        $headers .= "To: $to\r\n";
        $headers .= "Subject: $subject\r\n";
        $headers .= "Content-Type: multipart/mixed; boundary=\"$boundary\"\r\n\r\n";

        $message = "--$boundary\r\n";
        $message .= "Content-Type: text/html; charset=UTF-8\r\n\r\n";
        $message .= "$body\r\n\r\n";

        if ($attachments) {
            foreach ($attachments as $file) {
                $message .= "--$boundary\r\n";
                $message .= "Content-Type: application/octet-stream\r\n";
                $message .= "Content-Disposition: attachment; filename=\"" . basename($file['name']) . "\"\r\n\r\n";
                $message .= $file['content'] . "\r\n\r\n";
            }
        }

        $message .= "--$boundary--";
        return rtrim(strtr(base64_encode($headers . $message), '+/', '-_'), '=');
    }

    public function listEmails($maxResults = 20, $query = '')
    {
        $params = ['maxResults' => $maxResults];
        if ($query) $params['q'] = $query;
        return $this->apiCall('/gmail/v1/users/me/messages?' . http_build_query($params));
    }

    public function getEmail($messageId)
    {
        return $this->apiCall('/gmail/v1/users/me/messages/' . $messageId . '?format=full');
    }

    public function createDraft($to, $subject, $body)
    {
        $message = ['message' => ['raw' => $this->createRawEmail($to, $subject, $body, '')]];
        return $this->apiCall('/gmail/v1/users/me/drafts', 'POST', $message);
    }

    // ─── Google Calendar ───
    public function createCalendarEvent($eventData)
    {
        $event = [
            'summary' => $eventData['title'] ?? '',
            'description' => $eventData['description'] ?? '',
            'location' => $eventData['location'] ?? '',
            'start' => ['dateTime' => $eventData['start'] ?? '', 'timeZone' => $eventData['timezone'] ?? 'UTC'],
            'end' => ['dateTime' => $eventData['end'] ?? '', 'timeZone' => $eventData['timezone'] ?? 'UTC'],
            'attendees' => $eventData['attendees'] ?? [],
            'reminders' => ['useDefault' => false, 'overrides' => [
                ['method' => 'email', 'minutes' => $eventData['email_reminder'] ?? 1440],
                ['method' => 'popup', 'minutes' => $eventData['popup_reminder'] ?? 10]
            ]],
            'conferenceData' => ['createRequest' => ['requestId' => uniqid(), 'conferenceSolutionKey' => ['type' => 'hangoutsMeet']]]
        ];
        return $this->apiCall('/calendar/v3/calendars/primary/events?conferenceData=true', 'POST', $event);
    }

    public function listCalendarEvents($maxResults = 10)
    {
        return $this->apiCall('/calendar/v3/calendars/primary/events?maxResults=' . $maxResults . '&orderBy=startTime&singleEvents=true');
    }

    public function updateCalendarEvent($eventId, $eventData)
    {
        return $this->apiCall('/calendar/v3/calendars/primary/events/' . $eventId, 'PATCH', $eventData);
    }

    public function deleteCalendarEvent($eventId)
    {
        return $this->apiCall('/calendar/v3/calendars/primary/events/' . $eventId, 'DELETE');
    }

    // ─── Google Drive ───
    public function uploadFile($fileName, $content, $mimeType = 'application/pdf', $folderId = '')
    {
        $metadata = [
            'name' => $fileName,
            'mimeType' => $mimeType
        ];
        if ($folderId) $metadata['parents'] = [$folderId];

        if (preg_match('/[\r\n]/',$mimeType)) throw new InvalidArgumentException('Invalid media type');
        $boundary='bookme-'.bin2hex(random_bytes(16));
        $body="--$boundary\r\nContent-Type: application/json\r\n\r\n".json_encode($metadata,JSON_THROW_ON_ERROR)."\r\n--$boundary\r\nContent-Type: $mimeType\r\n\r\n".$content."\r\n--$boundary--\r\n";
        return ProviderHttp::json('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart','POST',['Authorization: Bearer '.$this->accessToken,'Content-Type: multipart/related; boundary='.$boundary],$body,$this->transport);
    }

    public function listFiles($folderId = '', $maxResults = 20)
    {
        $query = $folderId ? "'$folderId' in parents" : "'root' in parents";
        return $this->apiCall('/drive/v3/files?q=' . urlencode($query) . '&pageSize=' . $maxResults . '&fields=files(id,name,webViewLink,modifiedTime)');
    }

    public function shareFile($fileId, $email, $role = 'reader')
    {
        return $this->apiCall('/drive/v3/files/' . $fileId . '/permissions', 'POST', [
            'type' => 'user',
            'role' => $role,
            'emailAddress' => $email
        ]);
    }

    public function createFolder($name, $parentId = '')
    {
        $folder = ['name' => $name, 'mimeType' => 'application/vnd.google-apps.folder'];
        if ($parentId) $folder['parents'] = [$parentId];
        return $this->apiCall('/drive/v3/files', 'POST', $folder);
    }

    // ─── Google Contacts ───
    public function createContact($contactData)
    {
        $contact = [
            'names' => [['givenName' => $contactData['first_name'], 'familyName' => $contactData['last_name']]],
            'emailAddresses' => [['value' => $contactData['email'], 'type' => 'work']],
            'phoneNumbers' => [['value' => $contactData['phone'], 'type' => 'mobile']],
            'organizations' => [['name' => $contactData['company'] ?? '', 'title' => $contactData['title'] ?? '']]
        ];
        return $this->peopleApi('/v1/people:createContact', 'POST', $contact);
    }

    private function peopleApi(string $endpoint,string $method='GET',array $data=[]): array {
        if (!str_starts_with($endpoint,'/v1/people')) throw new InvalidArgumentException('Invalid People API endpoint');
        return ProviderHttp::json('https://people.googleapis.com'.$endpoint,$method,['Authorization: Bearer '.$this->accessToken,'Content-Type: application/json'],$method === 'GET' ? null : json_encode($data,JSON_THROW_ON_ERROR),$this->transport);
    }

    // ─── Google People ───
    public function getProfile()
    {
        return $this->apiCall('/oauth2/v2/userinfo');
    }

    // ─── Google Meet ───
    public function createMeetingLink($eventId)
    {
        $event = $this->apiCall('/calendar/v3/calendars/primary/events/' . $eventId);
        if (isset($event['conferenceData']['entryPoints'])) {
            foreach ($event['conferenceData']['entryPoints'] as $entry) {
                if ($entry['entryPointType'] === 'video') {
                    return $entry['uri'];
                }
            }
        }
        return $event['hangoutLink'] ?? '';
    }

    public function syncContacts($pdo, $adminId)
    {
        $account = ContactImports::account($pdo,'google',$adminId,$this->accessToken);
        $contacts = ContactImports::fetch('google',fn($endpoint)=>$this->peopleApi($endpoint));
        return ContactImports::persist($pdo,'google',$adminId,$account,$contacts);
    }
}
