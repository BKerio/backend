<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\Dependency;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use App\Mail\WelcomeMemberMail;

class MemberController extends Controller
{
    public function register(Request $request)
    {
        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'date_of_birth' => 'required|date',
            'national_id' => 'nullable|string|max:50',
            'email' => 'required|email|unique:members,email',
            'gender' => 'required|in:Male,Female',
            'marital_status' => 'required|in:Single,Married (Customary),Married (Church Wedding)',
            'is_baptized' => 'boolean',
            'takes_holy_communion' => 'boolean',
            'presbytery' => 'required|string|max:100',
            'parish' => 'required|string|max:100',
            'congregation' => 'required|string|max:100',
            'telephone' => 'nullable|string|max:30',
            'location_county' => 'nullable|string|max:100',
            'location_subcounty' => 'nullable|string|max:100',
            'password' => 'required|min:6|confirmed',
            'dependencies' => 'array',
            'dependencies.*.name' => 'required_with:dependencies|string|max:255',
            'dependencies.*.year_of_birth' => 'required_with:dependencies|integer|min:1900|max:'.date('Y'),
            'dependencies.*.birth_cert_number' => 'nullable|digits:9',
            'dependencies.*.is_baptized' => 'boolean',
            'dependencies.*.takes_holy_communion' => 'boolean',
            'dependencies.*.school' => 'nullable|string|max:255',
        ]);

        // Age auto-calc and national_id rule for 18+
        $age = Carbon::parse($validated['date_of_birth'])->age;
        if ($age >= 18 && empty($validated['national_id'])) {
            return response()->json(['status' => 422, 'message' => 'National ID is required for members aged 18+'], 422);
        }

        $ekanisa = $this->generateEkanisaNumber($validated['presbytery'], $validated['parish'], $validated['congregation']);

        return DB::transaction(function () use ($validated, $age, $ekanisa) {
            $member = Member::create([
                'full_name' => $validated['full_name'],
                'date_of_birth' => $validated['date_of_birth'],
                'age' => $age,
                'national_id' => $validated['national_id'] ?? null,
                'email' => $validated['email'],
                'gender' => $validated['gender'],
                'marital_status' => $validated['marital_status'],
                'is_baptized' => (bool)($validated['is_baptized'] ?? false),
                'takes_holy_communion' => (bool)($validated['takes_holy_communion'] ?? false),
                'presbytery' => $validated['presbytery'],
                'parish' => $validated['parish'],
                'congregation' => $validated['congregation'],
                'e_kanisa_number' => $ekanisa,
                'telephone' => $validated['telephone'] ?? null,
                'location_county' => $validated['location_county'] ?? null,
                'location_subcounty' => $validated['location_subcounty'] ?? null,
            ]);

            foreach (($validated['dependencies'] ?? []) as $dep) {
                // Application-level duplicate prevention
                $query = Dependency::query();
                if (!empty($dep['birth_cert_number'])) {
                    $query->where('birth_cert_number', $dep['birth_cert_number']);
                } else {
                    $query->where('name', $dep['name'])
                        ->where('year_of_birth', $dep['year_of_birth']);
                }
                $existing = $query->first();
                if ($existing) {
                    continue; // skip duplicates across the whole table
                }

                Dependency::create([
                    'member_id' => $member->id,
                    'name' => $dep['name'],
                    'year_of_birth' => $dep['year_of_birth'],
                    'birth_cert_number' => $dep['birth_cert_number'] ?? null,
                    'is_baptized' => (bool)($dep['is_baptized'] ?? false),
                    'takes_holy_communion' => (bool)($dep['takes_holy_communion'] ?? false),
                    'school' => $dep['school'] ?? null,
                ]);
            }

            try {
                Mail::to($member->email)->send(new WelcomeMemberMail($member));
            } catch (\Exception $e) {
                // ignore email failure
            }

            // Create or update a login account for this member (mandatory password)
            $user = User::where('email', $validated['email'])->first();
            if ($user) {
                $user->name = $validated['full_name'];
                $user->password = Hash::make($validated['password']);
                $user->save();
            } else {
                User::create([
                    'name' => $validated['full_name'],
                    'email' => $validated['email'],
                    'password' => Hash::make($validated['password']),
                ]);
            }

            return response()->json(['status' => 200, 'member' => $member]);
        });
    }

    private function generateEkanisaNumber(string $presbytery, string $parish, string $congregation): string
    {
        // Generate short unique E-Kanisa number with max length 8: format 'E-XXXXXX'
        // Where XXXXXX are digits. Ensure uniqueness across members.
        do {
            $rand = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $code = 'E-' . $rand; // total length 8
        } while (\App\Models\Member::where('e_kanisa_number', $code)->exists());
        return $code;
    }

    private function codeFromName(string $name): string
    {
        // No longer used for E-Kanisa number generation, keep for potential future use
        $upper = strtoupper(preg_replace('/[^A-Z]/i', '', $name));
        if (strlen($upper) >= 3) return substr($upper, 0, 3);
        if (strlen($upper) == 2) return $upper;
        if (strlen($upper) == 1) return $upper.'C';
        return 'XX';
    }

    public function me(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['status' => 401, 'message' => 'Unauthorized'], 401);
        }
        $member = Member::where('email', $user->email)->first();
        if (!$member) {
            return response()->json(['status' => 404, 'message' => 'Member not found'], 404);
        }
        $memberArray = $member->toArray();
        if (!empty($member->profile_image)) {
            $memberArray['profile_image_url'] = asset('storage/'.$member->profile_image);
        }
        return response()->json(['status' => 200, 'member' => $memberArray]);
    }

    public function updateMe(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['status' => 401, 'message' => 'Unauthorized'], 401);
        }
        $member = Member::where('email', $user->email)->first();
        if (!$member) {
            return response()->json(['status' => 404, 'message' => 'Member not found'], 404);
        }

        $validated = $request->validate([
            'full_name' => 'sometimes|required|string|max:255',
            'date_of_birth' => 'sometimes|required|date',
            'national_id' => 'nullable|string|max:50',
            'gender' => 'sometimes|required|in:Male,Female',
            'marital_status' => 'sometimes|required|in:Single,Married (Customary),Married (Church Wedding)',
            'is_baptized' => 'boolean',
            'takes_holy_communion' => 'boolean',
            'presbytery' => 'sometimes|required|string|max:100',
            'parish' => 'sometimes|required|string|max:100',
            'congregation' => 'sometimes|required|string|max:100',
            'telephone' => 'nullable|string|max:30',
            'location_county' => 'nullable|string|max:100',
            'location_subcounty' => 'nullable|string|max:100',
        ]);

        if (array_key_exists('date_of_birth', $validated)) {
            $validated['age'] = Carbon::parse($validated['date_of_birth'])->age;
        }

        $member->fill($validated);
        $member->save();

        return response()->json(['status' => 200, 'member' => $member, 'message' => 'Profile updated']);
    }

    public function updateAvatar(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['status' => 401, 'message' => 'Unauthorized'], 401);
        }
        $member = Member::where('email', $user->email)->first();
        if (!$member) {
            return response()->json(['status' => 404, 'message' => 'Member not found'], 404);
        }

        $request->validate([
            'image' => 'required|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        $path = $request->file('image')->store('profiles', 'public');
        $member->profile_image = $path;
        $member->save();

        return response()->json([
            'status' => 200,
            'profile_image' => $path,
            'profile_image_url' => asset('storage/'.$path)
        ]);
    }

    public function getDependents(Request $request)
    {
        $user = $request->user();
        $member = Member::where('email', $user->email)->first();

        if (!$member) {
            return response()->json(['status' => 404, 'message' => 'Member not found'], 404);
        }

        $dependents = Dependency::where('member_id', $member->id)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'status' => 200,
            'dependents' => $dependents
        ]);
    }

    public function addDependent(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'year_of_birth' => 'required|integer|min:1900|max:' . date('Y'),
            'birth_cert_number' => 'nullable|digits:9',
            'is_baptized' => 'boolean',
            'takes_holy_communion' => 'boolean',
            'school' => 'nullable|string|max:255',
        ]);

        $user = $request->user();
        $member = Member::where('email', $user->email)->first();

        if (!$member) {
            return response()->json(['status' => 404, 'message' => 'Member not found'], 404);
        }

        // Check for duplicate dependents globally (across all members)
        $duplicateCheck = Dependency::where('name', $validated['name'])
            ->where('year_of_birth', $validated['year_of_birth'])
            ->when($validated['birth_cert_number'], function($query, $certNumber) {
                return $query->where('birth_cert_number', $certNumber);
            })
            ->first();

        if ($duplicateCheck) {
            return response()->json([
                'status' => 409,
                'message' => 'A dependent with this name, birth year' . 
                           ($validated['birth_cert_number'] ? ', and birth certificate number' : '') . 
                           ' already exists in the system.'
            ], 409);
        }

        // Create new dependent
        $dependent = new Dependency([
            'member_id' => $member->id,
            'name' => $validated['name'],
            'year_of_birth' => $validated['year_of_birth'],
            'birth_cert_number' => $validated['birth_cert_number'],
            'is_baptized' => $validated['is_baptized'] ?? false,
            'takes_holy_communion' => $validated['takes_holy_communion'] ?? false,
            'school' => $validated['school'],
        ]);

        $dependent->save();

        return response()->json([
            'status' => 200,
            'message' => 'Dependent added successfully',
            'dependent' => $dependent
        ]);
    }

    public function updateDependent(Request $request, $id)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'year_of_birth' => 'required|integer|min:1900|max:' . date('Y'),
            'birth_cert_number' => 'nullable|digits:9',
            'is_baptized' => 'boolean',
            'takes_holy_communion' => 'boolean',
            'school' => 'nullable|string|max:255',
        ]);

        $user = $request->user();
        $member = Member::where('email', $user->email)->first();

        if (!$member) {
            return response()->json(['status' => 404, 'message' => 'Member not found'], 404);
        }

        $dependent = Dependency::where('id', $id)
            ->where('member_id', $member->id)
            ->first();

        if (!$dependent) {
            return response()->json(['status' => 404, 'message' => 'Dependent not found'], 404);
        }

        // Check for duplicate dependents globally (excluding current one)
        $duplicateCheck = Dependency::where('name', $validated['name'])
            ->where('year_of_birth', $validated['year_of_birth'])
            ->when($validated['birth_cert_number'], function($query, $certNumber) {
                return $query->where('birth_cert_number', $certNumber);
            })
            ->where('id', '!=', $id)
            ->first();

        if ($duplicateCheck) {
            return response()->json([
                'status' => 409,
                'message' => 'A dependent with this name, birth year' . 
                           ($validated['birth_cert_number'] ? ', and birth certificate number' : '') . 
                           ' already exists in the system.'
            ], 409);
        }

        // Update dependent
        $dependent->update([
            'name' => $validated['name'],
            'year_of_birth' => $validated['year_of_birth'],
            'birth_cert_number' => $validated['birth_cert_number'],
            'is_baptized' => $validated['is_baptized'] ?? false,
            'takes_holy_communion' => $validated['takes_holy_communion'] ?? false,
            'school' => $validated['school'],
        ]);

        return response()->json([
            'status' => 200,
            'message' => 'Dependent updated successfully',
            'dependent' => $dependent
        ]);
    }

}


