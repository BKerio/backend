<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Welcome to E-Kanisa</title>
</head>
<body>
    <h2>Welcome, {{ $member->full_name }}!</h2>
    <p>Thank you for registering with E-Kanisa. Below are your membership details:</p>
    <ul>
        <li>E-Kanisa Number: <strong>{{ $member->e_kanisa_number }}</strong></li>
        <li>Presbytery: {{ $member->presbytery }}</li>
        <li>Parish: {{ $member->parish }}</li>
        <li>Congregation: {{ $member->congregation }}</li>
        <li>Email: {{ $member->email }}</li>
        <li>Telephone: {{ $member->telephone }}</li>
    </ul>
    <p>We are blessed to have you in our community.</p>
</body>
</html>



