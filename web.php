
<?php
use App\Http\Controllers\StudentExamController;
use App\Models\Student;
use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;

/*
|--------------------------------------------------------------------------
| Question Paper JSON Helpers
|--------------------------------------------------------------------------
*/

if (!function_exists('readQuestionPapers')) {
    function readQuestionPapers(): array
    {
        $file = storage_path('app/question_papers.json');

        if (!file_exists($file)) {
            return [];
        }

        $data = json_decode(file_get_contents($file), true);

        return is_array($data) ? $data : [];
    }
}

if (!function_exists('saveQuestionPapers')) {
    function saveQuestionPapers(array $papers): bool
    {
        $file = storage_path('app/question_papers.json');

        $directory = dirname($file);

        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $json = json_encode(
            $papers,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        );

        if ($json === false) {
            return false;
        }

        return file_put_contents($file, $json) !== false;
    }

}
  Route::get('/', function () {
    return view('login');
});
// Admin Registration Routes
Route::get('/admin/register', function () {
    return view('admin.register');
});


// Student Registration Routes

Route::get('/student/register', function () {
    return view('student.register');
});

Route::post('/student/register', function (Request $request) {

    $request->validate([
        'name' => 'required|string|max:100',
        'username' => 'required|string|max:50|unique:students,username',
        'email' => 'required|email|max:100|unique:students,email',
        'password' => 'required|min:6|confirmed',
    ]);

    Student::create([
        'name' => $request->name,
        'username' => $request->username,
        'email' => $request->email,
        'password' => Hash::make($request->password),
    ]);

    return redirect('/')->with('success', 'Student registration successful! Please login.');
});
// Login Route
Route::post('/login', function (Request $request) {

    $request->validate([
        'username' => 'required',
        'password' => 'required',
        'role' => 'required|in:admin,student',
    ]);

    if ($request->role === 'admin') {
        $user = Admin::where('username', $request->username)->first();
    } else {
        $user = Student::where('username', $request->username)->first();
    }

    if ($user && Hash::check($request->password, $user->password)) {

        $request->session()->regenerate();
        $request->session()->put('logged_in', true);
        $request->session()->put('role', $request->role);
        $request->session()->put('user_id', $user->id);

        return redirect(
            $request->role === 'admin'
                ? '/admin/dashboard'
                : '/student/dashboard'
        );
    }

    return back()
        ->with('error', 'Invalid username or password!')
        ->withInput($request->only('username', 'role'));
});

/*
|--------------------------------------------------------------------------
| Admin Dashboard
|--------------------------------------------------------------------------
*/

Route::get('/admin/dashboard', function (Request $request) {
    if (!$request->session()->get('logged_in')) {
        return redirect('/');
    }

    if ($request->session()->get('role') !== 'admin') {
        abort(403, 'Admin access only.');
    }

    $papers = readQuestionPapers();

    return view('admin.dashboard', compact('papers'));
});

/*
|--------------------------------------------------------------------------
| Create Question Paper Page
|--------------------------------------------------------------------------
*/

Route::get('/admin/question-papers/create', function (Request $request) {
    if (!$request->session()->get('logged_in') ||
        $request->session()->get('role') !== 'admin') {
        abort(403, 'Admin access only.');
    }

    return view('admin.question-form', [
        'paper' => null,
        'mode' => 'create',
    ]);
});

/*
|--------------------------------------------------------------------------
| Save Manually Created Question Paper
|--------------------------------------------------------------------------
*/

Route::post('/admin/question-papers', function (Request $request) {
    if (!$request->session()->get('logged_in') ||
        $request->session()->get('role') !== 'admin') {
        abort(403, 'Admin access only.');
    }

    $data = $request->validate([
        'title' => 'required|string|max:150',
        'subject' => 'required|string|max:100',
        'semester' => 'nullable|string|max:30',
        'year' => 'nullable|integer|min:2000|max:2100',
        'total_marks' => 'required|integer|min:1|max:1000',
        'duration' => 'required|string|max:50',
        'instructions' => 'nullable|string|max:2000',
        'questions' => 'required|array|min:1',
        'questions.*.question' => 'required|string|max:3000',
        'questions.*.marks' => 'required|integer|min:1|max:1000',
    ]);

    $papers = readQuestionPapers();

    $papers[] = [
        'id' => uniqid('paper_', true),
        'type' => 'manual',
        'title' => $data['title'],
        'subject' => $data['subject'],
        'semester' => $data['semester'] ?? '',
        'year' => $data['year'] ?? '',
        'total_marks' => $data['total_marks'],
        'duration' => $data['duration'],
        'instructions' => $data['instructions'] ?? '',
        'questions' => array_values($data['questions']),
        'created_at' => now()->format('d-m-Y H:i'),
    ];

    if (!saveQuestionPapers($papers)) {
        return back()->withInput()->with('error', 'Question paper could not be saved.');
    }

    return redirect('/admin/dashboard')
        ->with('success', 'Question paper created successfully!');
});

/*
|--------------------------------------------------------------------------
| Edit Question Paper Page
|--------------------------------------------------------------------------
*/

Route::get('/admin/question-papers/{id}/edit', function (
    Request $request,
    string $id
) {
    if (!$request->session()->get('logged_in') ||
        $request->session()->get('role') !== 'admin') {
        abort(403, 'Admin access only.');
    }

    $paper = collect(readQuestionPapers())->firstWhere('id', $id);

    abort_if(!$paper || empty($paper['questions']), 404, 'Manual paper not found.');

    return view('admin.question-form', [
        'paper' => $paper,
        'mode' => 'edit',
    ]);
});

/*
|--------------------------------------------------------------------------
| Update Question Paper
|--------------------------------------------------------------------------
*/

Route::put('/admin/question-papers/{id}', function (
    Request $request,
    string $id
) {
    if (!$request->session()->get('logged_in') ||
        $request->session()->get('role') !== 'admin') {
        abort(403, 'Admin access only.');
    }

    $data = $request->validate([
        'title' => 'required|string|max:150',
        'subject' => 'required|string|max:100',
        'semester' => 'nullable|string|max:30',
        'year' => 'nullable|integer|min:2000|max:2100',
        'total_marks' => 'required|integer|min:1|max:1000',
        'duration' => 'required|string|max:50',
        'instructions' => 'nullable|string|max:2000',
        'questions' => 'required|array|min:1',
        'questions.*.question' => 'required|string|max:3000',
        'questions.*.marks' => 'required|integer|min:1|max:1000',
    ]);

    $papers = readQuestionPapers();
    $found = false;

    foreach ($papers as &$paper) {
        if (($paper['id'] ?? '') === $id &&
            !empty($paper['questions'])) {

            $paper['title'] = $data['title'];
            $paper['subject'] = $data['subject'];
            $paper['semester'] = $data['semester'] ?? '';
            $paper['year'] = $data['year'] ?? '';
            $paper['total_marks'] = $data['total_marks'];
            $paper['duration'] = $data['duration'];
            $paper['instructions'] = $data['instructions'] ?? '';
            $paper['questions'] = array_values($data['questions']);
            $paper['updated_at'] = now()->format('d-m-Y H:i');

            $found = true;
            break;
        }
    }

    unset($paper);

    abort_unless($found, 404, 'Manual paper not found.');

    if (!saveQuestionPapers($papers)) {
        return back()->withInput()->with('error', 'Changes could not be saved.');
    }

    return redirect('/admin/dashboard')
        ->with('success', 'Question paper updated successfully!');
});

/*
|--------------------------------------------------------------------------
| Review / Preview Question Paper
|--------------------------------------------------------------------------
*/

Route::get('/admin/question-papers/{id}/review', function (
    Request $request,
    string $id
) {
    if (!$request->session()->get('logged_in') ||
        $request->session()->get('role') !== 'admin') {
        abort(403, 'Admin access only.');
    }

    $paper = collect(readQuestionPapers())->firstWhere('id', $id);

    abort_if(!$paper || empty($paper['questions']), 404, 'Manual paper not found.');

    return view('admin.question-review', compact('paper'));
});

/*
|--------------------------------------------------------------------------
| Upload Existing PDF
|--------------------------------------------------------------------------
*/

Route::post('/admin/papers', function (Request $request) {
    if (!$request->session()->get('logged_in') ||
        $request->session()->get('role') !== 'admin') {
        abort(403, 'Admin access only.');
    }

    $data = $request->validate([
        'title' => 'required|string|max:150',
        'subject' => 'required|string|max:100',
        'semester' => 'nullable|string|max:30',
        'year' => 'nullable|integer|min:2000|max:2100',
        'pdf' => 'required|file|mimes:pdf|max:10240',
    ]);
     $directory = public_path('papers');

    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        return back()->with('error', 'Upload directory could not be created.');
    }

    $filename = uniqid('paper_', true) . '.pdf';

    try {
        $request->file('pdf')->move($directory, $filename);
    } catch (\Throwable $e) {
        return back()->with('error', 'PDF upload failed. Please try again.');
    }

    $papers = readQuestionPapers();

    $papers[] = [
        'id' => uniqid('paper_', true),
        'type' => 'pdf',
        'title' => $data['title'],
        'subject' => $data['subject'],
        'semester' => $data['semester'] ?? '',
        'year' => $data['year'] ?? '',
        'path' => 'papers/' . $filename,
        'created_at' => now()->format('d-m-Y H:i'),
    ];

    if (!saveQuestionPapers($papers)) {
        return back()->with('error', 'PDF uploaded but paper details could not be saved.');
    }

    return redirect('/admin/dashboard')
        ->with('success', 'PDF uploaded successfully!');
});

/*
|--------------------------------------------------------------------------
| Delete Question Paper
|--------------------------------------------------------------------------
*/

Route::delete('/admin/papers/{id}', function (
    Request $request,
    string $id
) {
    if (!$request->session()->get('logged_in') ||
        $request->session()->get('role') !== 'admin') {
        abort(403, 'Admin access only.');
    }

    $papers = readQuestionPapers();
    $remaining = [];
    $found = false;

    foreach ($papers as $paper) {
        if (($paper['id'] ?? '') === $id) {
            $found = true;

            if (!empty($paper['path'])) {
                $pdfPath = storage_path('app/public/' . $paper['path']);

                if (is_file($pdfPath)) {
                    unlink($pdfPath);
                }
            }
        } else {
            $remaining[] = $paper;
        }
    }

    if (!$found) {
        return redirect('/admin/dashboard')
            ->with('error', 'Question paper not found.');
    }

    if (!saveQuestionPapers($remaining)) {
        return redirect('/admin/dashboard')
            ->with('error', 'Could not save the updated paper list.');
    }

    return redirect('/admin/dashboard')
        ->with('success', 'Question paper deleted successfully!');
});

/*
|--------------------------------------------------------------------------
| Student Dashboard
|--------------------------------------------------------------------------
*/

Route::get('/student/dashboard', function (Request $request) {
    if (!$request->session()->get('logged_in')) {
        return redirect('/');
    }

    if ($request->session()->get('role') !== 'student') {
        abort(403, 'Student access only.');
    }

    $papers = readQuestionPapers();

    return view('student.dashboard', compact('papers'));
});

/*
|--------------------------------------------------------------------------
| Logout
|--------------------------------------------------------------------------
*/

Route::post('/logout', function (Request $request) {
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect('/');
})->name('logout');
Route::get('/student/exam/{paper}', [StudentExamController::class, 'start']);
Route::post('/student/exam/submit', [StudentExamController::class, 'submit']);
