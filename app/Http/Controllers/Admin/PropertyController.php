<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePropertyRequest;
use App\Http\Requests\Admin\UpdatePropertyRequest;
use App\Models\AuditLog;
use App\Models\Property;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PropertyController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->string('search'));

        $properties = Property::withCount('rooms')
            ->visibleTo($request->user())
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.properties.index', [
            'properties' => $properties,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        abort_unless(request()->user()->isAdmin(), 403, 'Hanya administrator yang dapat menambah properti.');

        return view('admin.properties.create');
    }

    public function store(StorePropertyRequest $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403, 'Hanya administrator yang dapat menambah properti.');

        $property = Property::create($request->validated());

        AuditLogger::record(
            AuditLog::EVENT_PROPERTY_CREATED,
            $property,
            "Properti {$property->name} ditambahkan.",
            [],
            $this->propertySnapshot($property),
        );

        return redirect()->route('admin.properties.index')
            ->with('success', 'Properti berhasil ditambahkan.');
    }

    public function edit(Property $property): View
    {
        return view('admin.properties.edit', compact('property'));
    }

    public function update(UpdatePropertyRequest $request, Property $property): RedirectResponse
    {
        $before = $this->propertySnapshot($property);

        $property->update($request->validated());

        $changes = AuditLogger::diff($before, $this->propertySnapshot($property->fresh()));

        if ($changes['new'] !== []) {
            AuditLogger::record(
                AuditLog::EVENT_PROPERTY_UPDATED,
                $property,
                "Properti {$property->name} diperbarui.",
                $changes['old'],
                $changes['new'],
            );
        }

        return redirect()->route('admin.properties.index')
            ->with('success', 'Properti berhasil diperbarui.');
    }

    public function destroy(Property $property): RedirectResponse
    {
        abort_unless(request()->user()->isAdmin(), 403, 'Hanya administrator yang dapat menghapus properti.');

        if ($property->rooms()->exists()) {
            return back()->with('error', 'Properti tidak dapat dihapus karena masih memiliki kamar.');
        }

        $snapshot = $this->propertySnapshot($property);
        $name = $property->name;

        $property->delete();

        AuditLogger::record(
            AuditLog::EVENT_PROPERTY_DELETED,
            $property,
            "Properti {$name} dihapus.",
            $snapshot,
        );

        return redirect()->route('admin.properties.index')
            ->with('success', 'Properti berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function propertySnapshot(Property $property): array
    {
        return AuditLogger::snapshot($property, ['name', 'address', 'description']);
    }
}
