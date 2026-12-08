import React from 'react';
import { Skeleton } from './UI';

export function AppBootSkeleton() {
	return (
		<div className="space-y-6 animate-pulse" aria-busy="true" aria-label="Bootstrapping workspace">
			<div className="flex items-center justify-between gap-4">
				<div className="space-y-2">
					<Skeleton className="h-6 w-48" />
					<Skeleton className="h-4 w-72" />
				</div>
				<Skeleton className="h-9 w-36 rounded-xl" />
			</div>
			<DashboardSkeleton />
		</div>
	);
}

export function DashboardSkeleton() {
	return (
		<div className="space-y-6" aria-busy="true" aria-label="Loading dashboard">
			<div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
				{[0, 1, 2, 3].map((i) => (
					<div key={i} className="bg-white border border-zinc-200/80 rounded-2xl p-5 flex items-start justify-between">
						<div className="space-y-2.5 flex-1">
							<Skeleton className="h-3 w-24" />
							<Skeleton className="h-7 w-16" />
							<Skeleton className="h-3 w-32" />
						</div>
						<Skeleton className="h-10 w-10 rounded-xl shrink-0" />
					</div>
				))}
			</div>
			<div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
				<div className="lg:col-span-2 bg-white border border-zinc-200/80 rounded-2xl p-6 space-y-4">
					<div className="flex items-center justify-between">
						<Skeleton className="h-5 w-44" />
						<Skeleton className="h-4 w-32" />
					</div>
					<div className="h-52 flex items-end gap-2 pt-6 px-2">
						{[40, 65, 30, 80, 55, 90, 45, 70, 60, 85, 50, 75].map((h, idx) => (
							<div
								key={idx}
								style={{ height: `${h}%` }}
								className="flex-1 animate-pulse rounded-t-md bg-zinc-200/80"
							/>
						))}
					</div>
				</div>
				<div className="space-y-6">
					<div className="bg-white border border-zinc-200/80 rounded-2xl p-6 space-y-3">
						<Skeleton className="h-5 w-36" />
						<Skeleton className="h-14 w-full rounded-xl" />
						<Skeleton className="h-14 w-full rounded-xl" />
					</div>
					<div className="bg-white border border-zinc-200/80 rounded-2xl p-6 space-y-3">
						<Skeleton className="h-5 w-32" />
						<Skeleton className="h-4 w-full" />
						<Skeleton className="h-4 w-5/6" />
						<Skeleton className="h-4 w-2/3" />
					</div>
				</div>
			</div>
		</div>
	);
}

export function SettingsSkeleton() {
	return (
		<div className="bg-white border border-zinc-200/80 rounded-2xl p-6 space-y-6" aria-busy="true">
			<div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
				<Skeleton className="h-12 w-full rounded-xl" />
				<Skeleton className="h-12 w-full rounded-xl" />
			</div>
			<div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
				{[0, 1, 2, 3, 4, 5, 6, 7].map((i) => (
					<div key={i} className="border border-zinc-200/80 rounded-xl p-3 flex items-center gap-3">
						<Skeleton className="h-10 w-10 rounded-xl shrink-0" />
						<div className="space-y-1.5 flex-1">
							<Skeleton className="h-3.5 w-20" />
							<Skeleton className="h-2.5 w-12" />
						</div>
					</div>
				))}
			</div>
			<div className="space-y-3 pt-2">
				<Skeleton className="h-10 w-full rounded-xl" />
				<Skeleton className="h-10 w-2/3 rounded-xl" />
			</div>
		</div>
	);
}

export function LogsSkeleton() {
	return (
		<div className="space-y-3 py-2" aria-busy="true" aria-label="Loading email logs">
			{[0, 1, 2, 3, 4, 5].map((i) => (
				<div key={i} className="flex items-center gap-4 px-5 py-3 border-b border-zinc-100 last:border-b-0">
					<Skeleton className="h-4 w-4 rounded-md shrink-0" />
					<Skeleton className="h-6 w-20 rounded-full shrink-0" />
					<div className="flex-1 space-y-1.5">
						<Skeleton className="h-4 w-64" />
						<Skeleton className="h-3 w-40" />
					</div>
					<Skeleton className="h-4 w-24 hidden sm:block" />
					<Skeleton className="h-4 w-28 hidden md:block" />
				</div>
			))}
		</div>
	);
}

export function LogDetailSkeleton() {
	return (
		<div className="p-6 space-y-6" aria-busy="true" aria-label="Loading email details">
			<div className="flex gap-2">
				<Skeleton className="h-8 w-24 rounded-lg" />
				<Skeleton className="h-8 w-20 rounded-lg" />
				<Skeleton className="h-8 w-24 rounded-lg" />
			</div>
			<div className="grid grid-cols-1 sm:grid-cols-2 gap-4 bg-zinc-50 rounded-xl p-4 border border-zinc-200/70">
				<Skeleton className="h-4 w-48" />
				<Skeleton className="h-4 w-32" />
				<Skeleton className="h-4 w-56" />
				<Skeleton className="h-4 w-40" />
			</div>
			<Skeleton className="h-72 w-full rounded-xl" />
			<Skeleton className="h-28 w-full rounded-xl" />
		</div>
	);
}

export function ReportsSkeleton() {
	return (
		<div className="space-y-6" aria-busy="true" aria-label="Loading email reports">
			<div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
				{[0, 1, 2, 3].map((i) => (
					<div key={i} className="bg-white border border-zinc-200/80 rounded-2xl p-5 space-y-2.5">
						<Skeleton className="h-3 w-24" />
						<Skeleton className="h-7 w-20" />
					</div>
				))}
			</div>
			<div className="bg-white border border-zinc-200/80 rounded-2xl p-6 space-y-4">
				<Skeleton className="h-5 w-40" />
				<Skeleton className="h-52 w-full rounded-xl" />
			</div>
			<div className="bg-white border border-zinc-200/80 rounded-2xl p-6 space-y-3">
				<Skeleton className="h-5 w-44" />
				<Skeleton className="h-10 w-full rounded-lg" />
				<Skeleton className="h-10 w-full rounded-lg" />
			</div>
		</div>
	);
}

export function ToolsSkeleton() {
	return (
		<div className="bg-white border border-zinc-200/80 rounded-2xl p-6 space-y-4" aria-busy="true">
			<Skeleton className="h-5 w-44" />
			<Skeleton className="h-10 w-full rounded-xl" />
			<Skeleton className="h-10 w-3/4 rounded-xl" />
			<Skeleton className="h-24 w-full rounded-xl" />
		</div>
	);
}
