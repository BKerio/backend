<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Member;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;
use App\Mail\ResetCodeMail;

class AuthController extends Controller
{
    function Register(Request $R)
    {
        try {
            $cred = new User();
            $cred->name = $R->name;
            $cred->email = $R->email;
            $cred->password = Hash::make($R->password);
            $cred->save();
            $response = ['status' => 200, 'message' => 'Register Successfully! Welcome to Our Community'];
            return response()->json($response);
        } catch (Exception $e) {
            $response = ['status' => 500, 'message' => $e];
        }
    }

    function Login(Request $R){
        // Accept either email or e-kanisa number as identifier
        $identifier = $R->input('identifier', $R->input('email'));
        $password = $R->input('password');

        $user = null;
        if ($identifier) {
            if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
                $user = User::where('email', $identifier)->first();
            } else {
                $member = Member::where('e_kanisa_number', $identifier)->first();
                if ($member) {
                    $user = User::where('email', $member->email)->first();
                }
            }
        }

        if($user && Hash::check($password,$user->password)){
            $token = $user->createToken('Personal Access Token')->plainTextToken;
            
            // Get member's e-kanisa number
            $member = Member::where('email', $user->email)->first();
            $user->e_kanisa_number = $member ? $member->e_kanisa_number : null;
            
            $response = ['status' => 200, 'token' => $token, 'user' => $user, 'message' => 'Successfully Login! Welcome Back'];
            return response()->json($response);
        }else if(!$user){
            $response = ['status' => 500, 'message' => 'No account found with this email'];
            return response()->json($response);

        }else{
            $response = ['status' => 500, 'message' => 'Wrong email or password! please try again'];
            return response()->json($response); 
        }

    
        
    }

    // Send 6-digit reset code to user's email (accepts email or e-kanisa number as identifier)
    function forgotPassword(Request $R)
    {
        $R->validate([
            'identifier' => 'required',
        ]);

        $identifier = $R->input('identifier');
        $email = null;
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $email = $identifier;
        } else {
            $member = Member::where('e_kanisa_number', $identifier)->first();
            if ($member) {
                $email = $member->email;
            }
        }

        if (!$email) {
            return response()->json(['status' => 404, 'message' => 'No account found for provided identifier'], 404);
        }

        $user = User::where('email', $email)->first();
        if (!$user) {
            return response()->json(['status' => 404, 'message' => 'No user account found for this email'], 404);
        }

        $code = random_int(100000, 999999);
        $hashedCode = Hash::make((string)$code);

        DB::table('password_resets')->updateOrInsert(
            ['email' => $email],
            ['token' => $hashedCode, 'created_at' => now()]
        );

        try {
            Mail::to($email)->send(new ResetCodeMail($code));
            return response()->json(['status' => 200, 'message' => 'Reset code sent to email']);
        } catch (Exception $e) {
            return response()->json(['status' => 500, 'message' => 'Failed to send email']);
        }
    }

    // Verify the 6-digit code
    function verifyResetCode(Request $R)
    {
        $R->validate([
            'email' => 'required|email',
            'code' => 'required|digits:6',
        ]);

        $record = DB::table('password_resets')->where('email', $R->email)->first();
        if (!$record) {
            return response()->json(['status' => 404, 'message' => 'No reset request found'], 404);
        }

        $expired = Carbon::parse($record->created_at)->addMinutes(15)->isPast();
        if ($expired) {
            return response()->json(['status' => 410, 'message' => 'Reset code expired'], 410);
        }

        if (!Hash::check((string)$R->code, $record->token)) {
            return response()->json(['status' => 422, 'message' => 'Invalid code'], 422);
        }

        return response()->json(['status' => 200, 'message' => 'Code verified']);
    }

    // Reset password after verification
    function resetPassword(Request $R)
    {
        $R->validate([
            'email' => 'required|email',
            'code' => 'required|digits:6',
            'password' => 'required|min:6|confirmed',
        ]);

        $record = DB::table('password_resets')->where('email', $R->email)->first();
        if (!$record) {
            return response()->json(['status' => 404, 'message' => 'No reset request found'], 404);
        }

        $expired = Carbon::parse($record->created_at)->addMinutes(15)->isPast();
        if ($expired) {
            return response()->json(['status' => 410, 'message' => 'Reset code expired'], 410);
        }

        if (!Hash::check((string)$R->code, $record->token)) {
            return response()->json(['status' => 422, 'message' => 'Invalid code'], 422);
        }

        $user = User::where('email', $R->email)->first();
        if (!$user) {
            return response()->json(['status' => 404, 'message' => 'No account found with this email'], 404);
        }

        $user->password = Hash::make($R->password);
        $user->save();

        DB::table('password_resets')->where('email', $R->email)->delete();

        return response()->json(['status' => 200, 'message' => 'Password reset successful']);
    }
}
