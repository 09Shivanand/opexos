import { Component, type ErrorInfo, type ReactNode } from 'react'
import { Button } from '@/components/ui/button'

interface State {
  error: Error | null
}

/** Last line of defence for rendering errors. Shows a recovery path, never a stack trace. */
export class ErrorBoundary extends Component<{ children: ReactNode }, State> {
  state: State = { error: null }

  static getDerivedStateFromError(error: Error): State {
    return { error }
  }

  componentDidCatch(error: Error, info: ErrorInfo) {
    // Hook for an error-tracking service (Phase 13). Console in development only.
    if (import.meta.env.DEV) console.error(error, info.componentStack)
  }

  render() {
    if (!this.state.error) return this.props.children
    return (
      <div role="alert" className="mx-auto mt-24 max-w-md px-4 text-center">
        <h1 className="text-xl font-semibold text-ink">This page stopped working</h1>
        <p className="mt-2 text-base text-ink-secondary">Your data is safe. Reload the page to continue; if it happens again, tell your administrator what you were doing.</p>
        <Button className="mt-5" onClick={() => window.location.reload()}>Reload page</Button>
      </div>
    )
  }
}
